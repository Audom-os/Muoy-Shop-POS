<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Support\Photo;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Copies the catalogue of the old rented shop (Zobaze) into this one.
 * Safe to run again: known products are left alone unless --update is given.
 */
class ImportZobaze extends Command
{
    protected $signature = 'shop:import-zobaze
        {source=https://muoyshop.zobaze.shop/api/catalog : Address or file of the catalogue}
        {--update : Also set price and stock of products imported earlier to what Zobaze says now}
        {--no-photos : Leave photos out}';

    protected $description = 'Import categories, products, prices, stock and photos from the Zobaze shop';

    private const ICONS = [
        'ខ្សែក្រវាត់' => 'belt', 'ខ្សែក' => 'necklace', 'ខ្សែ' => 'bracelet', 'កងដៃ' => 'bracelet', 'ចិញ្ចៀន' => 'ring',
        'ក្រវិល' => 'earrings', 'នាឡិកា' => 'watch', 'វ៉ែនតា' => 'glasses', 'កាបូប' => 'bag', 'ថង់' => 'bag', 'មួក' => 'hat',
        'ដង្កៀប' => 'clip', 'បន្តោងសោរ' => 'keychain', 'ស្រោមជើង' => 'socks', 'Skin' => 'cream', 'តុក្កតា' => 'toy',
    ];

    private const MAX_SIDE = 1200;

    private const MAX_PHOTOS = 6;

    public function handle(): int
    {
        $source = $this->argument('source');
        $catalog = json_decode(
            preg_match('#^https?://#', $source) ? Http::timeout(120)->retry(3, 2000)->get($source)->throw()->body() : file_get_contents($source),
            true, flags: JSON_THROW_ON_ERROR
        );
        $items = collect($catalog['products'] ?? []);
        if ($items->isEmpty()) {
            $this->error('The catalogue has no products. Nothing was changed.');

            return self::FAILURE;
        }

        [$added, $updated] = DB::transaction(fn () => $this->products($items, $this->categories($items, collect($catalog['categories'] ?? []))));
        $this->info("Products: {$added} added, {$updated} updated, {$items->count()} in the catalogue.");

        return $this->option('no-photos') || $this->photos($items) ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, int> Zobaze category id => our category id; empty categories are skipped */
    private function categories(Collection $items, Collection $categories): array
    {
        $used = $items->pluck('categoryId')->flip();
        $map = [];
        foreach ($categories->sortBy('position')->values() as $i => $row) {
            if ($used->has($row['oId'])) {
                $name = $this->clean($row['name']);
                $category = Category::firstOrNew(['name' => $name]);
                if (! $category->exists) {
                    $category->icon = $this->icon($name);
                }
                $category->fill(['sort_order' => $i + 1])->save();
                $map[$row['oId']] = $category->id;
            }
        }

        return $map;
    }

    /** @return array{int, int} added, updated */
    private function products(Collection $items, array $categories): array
    {
        $known = Product::whereNotNull('source_id')->get()->keyBy('source_id');
        $skus = Product::whereNotNull('sku')->pluck('sku')->mapWithKeys(fn ($sku) => [mb_strtolower($sku) => true])->all();
        $sharing = $items->countBy(fn ($row) => mb_strtolower($this->code($row['title']) ?? ''));
        $added = $updated = 0;
        $itemOf = fn (string $sourceId) => strtok($sourceId, '|');
        $imported = $known->keyBy(fn ($product) => $itemOf($product->source_id));

        // The website lists the newest id first, so going backwards keeps Zobaze's own order.
        foreach ($items->reverse() as $row) {
            [$price, $sale] = $this->prices($row['price']);
            $stock = max(0, (int) $row['stock']);
            $product = $known->get($row['id']);

            if ($product) {
                if ($this->option('update')) {
                    $product->update(['price' => $price, 'sale_price' => $sale]);
                    if ($stock !== $product->stock) {
                        $product->moveStock($stock - $product->stock, 'adjust', 'កែតាម Zobaze');
                    }
                    $updated++;
                }

                continue;
            }

            $title = $this->clean($row['title']);
            $variant = $this->clean($row['variantName'] ?? '');
            $product = new Product([
                'category_id' => $categories[$row['categoryId']] ?? $this->guessCategory($title),
                'name' => Product::fullName($title, $variant),
                'variant' => $variant === '' ? null : $variant,
                'sku' => $this->sku($this->code($title), $sharing, $skus),
                'cost' => 0, // Zobaze does not publish what the shop paid.
                'price' => $price,
                'sale_price' => $sale,
                'low_stock' => 1,
                'images' => [],
                'is_visible' => true,
                'is_featured' => false,
            ]);
            $product->source_id = $row['id'];
            if ($sameItem = $imported->get($itemOf($row['id']))) {
                $product->joinGroupOf($sameItem);
            }
            $product->save();
            $imported->put($itemOf($row['id']), $product);
            if ($product->sku === null) {
                $product->update(['sku' => $this->unique(sprintf('MS%04d', $product->id), $skus)]);
            }
            if ($stock > 0) {
                $product->moveStock($stock, 'in', 'នាំចូលពី Zobaze');
            }
            $added++;
        }

        return [$added, $updated];
    }

    /** Fetches missing photos, shrinks them, and gives them to products that have none. */
    private function photos(Collection $items): bool
    {
        $products = Product::whereNotNull('source_id')->get()->keyBy('source_id');
        $items = $items->filter(fn ($row) => $products->has($row['id']) && ! $products[$row['id']]->images);
        $urls = $items->flatMap(fn ($row) => $this->photoUrls($row))->unique()->values();
        $missing = $urls->reject(fn ($url) => Storage::disk('uploads')->exists($this->photo($url)));
        $failed = [];
        File::ensureDirectoryExists(storage_path('app/zobaze/originals'));
        $bar = $this->output->createProgressBar($missing->count());

        foreach ($missing->chunk(8) as $chunk) {
            $wanted = $chunk->reject(fn ($url) => is_file($this->original($url)));
            $answers = $wanted->isEmpty() ? [] : Http::pool(fn (Pool $pool) => $wanted
                ->map(fn ($url) => $pool->as($url)->timeout(60)->retry(3, 1500, throw: false)->get($url))->all());
            foreach ($chunk as $url) {
                $answer = $answers[$url] ?? null;
                if ($answer instanceof Response && $answer->successful()) {
                    file_put_contents($this->original($url), $answer->body());
                }
                if (! $this->shrink($url)) {
                    $failed[] = $url;
                }
                $bar->advance();
            }
        }
        $bar->finish();
        $this->newLine();

        foreach ($items as $row) {
            $images = $this->photoUrls($row)->diff($failed)->map(fn ($url) => '/uploads/'.$this->photo($url))->values()->all();
            $products[$row['id']]->update(['images' => $images]);
        }

        $this->info("Photos: {$urls->count()} for products without one, {$missing->count()} were missing, ".count($failed).' failed.');
        foreach ($failed as $url) {
            $this->warn("Could not use {$url}");
        }

        return $failed === [];
    }

    private function photoUrls(array $row): Collection
    {
        return collect($row['images'] ?? [])->sortBy('position')->pluck('url')
            ->filter(fn ($url) => str_starts_with($url, 'https://'))->unique()->take(self::MAX_PHOTOS)->values();
    }

    private function key(string $url): string
    {
        return substr(sha1(strtok($url, '?')), 0, 24);
    }

    private function photo(string $url): string
    {
        return "products/{$this->key($url)}.jpg";
    }

    /** Full-size photos are kept here, because the rented shop will be closed one day. */
    private function original(string $url): string
    {
        return storage_path("app/zobaze/originals/{$this->key($url)}");
    }

    private function shrink(string $url): bool
    {
        $file = $this->original($url);
        $photo = is_file($file) ? Photo::fit(file_get_contents($file), self::MAX_SIDE) : null;

        return $photo !== null
            && Storage::disk('uploads')->put($this->photo($url), $photo)
            && Photo::makeThumb($this->photo($url));
    }

    /** @return array{float, ?float} price, sale price */
    private function prices(array $price): array
    {
        $now = (float) $price['regular'];
        $before = (float) ($price['mrp'] ?? 0);

        return $before > $now ? [$before, $now] : [$now, null];
    }

    private function clean(string $text): string
    {
        return trim(preg_replace(['/[\x{200B}-\x{200D}\x{FEFF}]/u', '/\s+/u'], ['', ' '], $text));
    }

    /** The shop writes its item code at the end of the title, e.g. «ខ្សែក 278978» or «វ៉ែនតា SU07780». */
    private function code(string $title): ?string
    {
        return preg_match_all('/(?<![A-Za-z0-9])[A-Za-z]{0,4}-?\d{3,}[A-Za-z]?(?![A-Za-z0-9])/', $this->clean($title), $m) ? end($m[0]) : null;
    }

    private function sku(?string $code, Collection $sharing, array &$skus): ?string
    {
        if ($code === null) {
            return null;
        }

        return $this->unique($code, $skus, $sharing[mb_strtolower($code)] > 1);
    }

    /** Colours of one item share a code, so they become 9768-1, 9768-2, … */
    private function unique(string $sku, array &$skus, bool $number = false): string
    {
        $try = $number ? "{$sku}-1" : $sku;
        for ($n = 2; isset($skus[mb_strtolower($try)]); $n++) {
            $try = "{$sku}-{$n}";
        }
        $skus[mb_strtolower($try)] = true;

        return $try;
    }

    private function icon(string $name): string
    {
        return collect(self::ICONS)->first(fn ($icon, $start) => str_starts_with($name, $start), 'other');
    }

    private function guessCategory(string $title): int
    {
        $match = Category::all()->sortByDesc(fn ($c) => strlen($c->name))->first(fn ($c) => str_starts_with($title, $c->name));

        return ($match ?? Category::firstOrCreate(['name' => 'ផ្សេងៗ'], ['icon' => 'other', 'sort_order' => 999]))->id;
    }
}
