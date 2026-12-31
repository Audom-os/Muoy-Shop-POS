<?php

namespace App\Imports;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\InventoryColumns;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Reads an Excel or CSV file of products: our own export, or one from Zobaze.
 * Items the shop already has are never added twice. What happens to them is up to the mode.
 */
class InventoryImport
{
    public const NEW_ONLY = 'new';

    public const FILL = 'fill'; // also what is still missing: a cost of $0, a barcode we made up ourselves

    public const UPDATE = 'update'; // also prices, cost and stock as in the file

    public const MAX_ROWS = 10000;

    private const OTHER = 'ផ្សេងៗ';

    private const NOTE = 'នាំចូលពី Excel';

    private const LABELS = ['price' => 'តម្លៃលក់', 'sale_price' => 'តម្លៃបញ្ចុះ', 'cost' => 'ថ្លៃដើម', 'stock' => 'ស្តុក', 'low_stock' => 'ប្រាប់ពេលសល់'];

    /** @var array<int, string> row number in the file => what is wrong with it */
    private array $problems = [];

    /** @var array<int, array> row number => what the file says; a column that is empty or not there is left out */
    private array $rows = [];

    public function __construct(private bool $setsCost = true, private bool $setsStock = true) {}

    /** False when no sheet has a heading with a name and a price. */
    public function read(string $file, string $type): bool
    {
        try {
            $reader = IOFactory::createReader($type === 'csv' ? 'Csv' : 'Xlsx');
            $reader->setReadDataOnly(true);
            $book = $reader->load($file);
        } catch (Throwable) {
            return false;
        }

        foreach ($book->getAllSheets() as $sheet) {
            $cells = $sheet->toArray(null, false, false, false);
            foreach (array_slice($cells, 0, 10, true) as $at => $row) {
                if ($columns = InventoryColumns::find($row)) {
                    foreach (array_slice($cells, $at + 1, null, true) as $i => $row) {
                        $values = array_map(fn ($c) => $row[$c], $columns);
                        foreach ($values as $column => $value) {
                            // Formulas are not run here: the answer Excel saved with them is used.
                            if (is_string($value) && str_starts_with($value, '=') && $sheet->getCell([$columns[$column] + 1, $i + 1])->isFormula()) {
                                $values[$column] = $sheet->getCell([$columns[$column] + 1, $i + 1])->getOldCalculatedValue();
                            }
                        }
                        $this->row($i + 1, $values);
                    }
                    $book->disconnectWorksheets();

                    return true;
                }
            }
        }

        return false;
    }

    public function count(): int
    {
        return count($this->rows) + count($this->problems);
    }

    /** What would happen, without changing anything. */
    public function preview(): array
    {
        $plan = $this->plan();
        $changes = fn (string $mode) => collect($plan['known'])->map(fn ($pair) => $this->changes(...$pair, mode: $mode))->filter();
        $count = fn (Collection $changes) => ['products' => $changes->count()] + $changes->flatMap(fn ($change) => array_keys($change))->countBy()->all();

        return [
            'rows' => $this->count(),
            'new' => count($plan['new']),
            'known' => count($plan['known']) + $plan['twice'],
            'fill' => $count($changes(self::FILL)),
            'update' => $count($changes(self::UPDATE)),
            'categories' => $this->missingCategories($plan['new'])->values(),
            'items' => collect($plan['new'])->take(200)->map(fn ($row) => [
                'name' => Product::fullName($row['name'], $row['variant'] ?? null), 'price' => $row['price'], 'stock' => $this->firstStock($row),
            ])->values(),
            'problems' => collect($this->problems)->map(fn ($text, $row) => ['row' => $row, 'text' => $text])->values()->take(50),
            'problems_count' => count($this->problems),
        ];
    }

    /** @return array{added: int, changed: int} */
    public function run(string $mode, bool $visible = false): array
    {
        return DB::transaction(function () use ($mode, $visible) {
            $plan = $this->plan(lock: true);
            $changed = $mode === self::NEW_ONLY ? 0 : $this->change($plan['known'], $mode);
            $this->add($plan['new'], $plan['products'], $visible);

            return ['added' => count($plan['new']), 'changed' => $changed];
        });
    }

    private function row(int $number, array $cells): void
    {
        $text = fn (string $column) => trim(preg_replace(['/[\x{200B}-\x{200D}\x{FEFF}]/u', '/\s+/u'], ['', ' '], is_scalar($cells[$column] ?? null) ? (string) $cells[$column] : ''));
        $row = array_filter(['name' => $text('name'), 'variant' => $text('variant'), 'sku' => $text('sku'), 'category' => $text('category')], fn ($value) => $value !== '');
        if (! $row && $text('price') === '') {
            return; // an empty line
        }

        $problem = match (true) {
            ! isset($row['name']) => 'គ្មានឈ្មោះទំនិញ',
            mb_strlen($row['name']) > 150 => 'ឈ្មោះវែងពេក',
            mb_strlen($row['variant'] ?? '') > 100 => 'ពណ៌ / ម៉ូដ វែងពេក',
            mb_strlen($row['sku'] ?? '') > 50 => 'កូដវែងពេក',
            mb_strlen($row['category'] ?? '') > 100 => 'ឈ្មោះប្រភេទវែងពេក',
            $text('price') === '' => 'គ្មានតម្លៃលក់',
            default => null,
        };
        foreach (self::LABELS as $column => $label) {
            $value = str_replace(['$', ',', ' '], '', $text($column));
            if ($value === '' || $problem) {
                continue;
            }
            $whole = in_array($column, ['stock', 'low_stock'], true);
            $wrong = ! is_numeric($value) || abs((float) $value) > ($whole ? 1000000 : 9999999) || ((float) $value < 0 && $column !== 'stock') || ($whole && (float) $value !== floor((float) $value));
            $problem = $wrong ? "{$label} «{$text($column)}» មិនត្រឹមត្រូវ" : null;
            $row[$column] = $wrong ? null : ($whole ? (int) $value : round((float) $value, 2));
        }
        if (! $problem && isset($row['sale_price']) && $row['sale_price'] >= $row['price']) {
            $problem = 'តម្លៃបញ្ចុះត្រូវតិចជាងតម្លៃលក់';
        }
        if ($problem) {
            $this->problems[$number] = $problem;

            return;
        }

        if (($shown = InventoryColumns::key($text('is_visible'))) !== '') {
            $row['is_visible'] = ! in_array($shown, ['ទេ', 'no', 'false', '0'], true);
        }
        $this->rows[$number] = array_diff_key($row, $this->setsCost ? [] : ['cost' => 0], $this->setsStock ? [] : ['stock' => 0]);
    }

    /**
     * Which rows are new and which product each other row is.
     * A code decides only when one row has it and no other row has that product's name: the colours of an item share theirs at Zobaze.
     *
     * @return array{products: Collection, new: array, known: array<int, array{Product, array}>, twice: int}
     */
    private function plan(bool $lock = false): array
    {
        $products = Product::query()->when($lock, fn ($q) => $q->lockForUpdate())->orderBy('id')->get();
        $bySku = $products->whereNotNull('sku')->keyBy(fn ($p) => InventoryColumns::key($p->sku));
        $byName = $products->groupBy(fn ($p) => $this->nameKey($p->title(), $p->variant));
        $uses = collect($this->rows)->countBy(fn ($row) => InventoryColumns::key($row['sku'] ?? ''));

        $named = collect($this->rows)->mapWithKeys(fn ($row) => [$this->nameKey($row['name'], $row['variant'] ?? null) => true]);

        $new = $known = [];
        $twice = 0;
        foreach ($this->rows as $row) {
            $code = InventoryColumns::key($row['sku'] ?? '');
            $name = $this->nameKey($row['name'], $row['variant'] ?? null);
            $product = $code !== '' && $uses[$code] === 1 ? $bySku->get($code) : null;
            if ($product && ($its = $this->nameKey($product->title(), $product->variant)) !== $name && $named->has($its)) {
                $product = null;
            }
            $product ??= $this->nearest($byName->get($name, collect()), $row, $known);
            if ($product ? isset($known[$product->id]) : isset($new[$name])) {
                $twice++;
            } elseif ($product) {
                // Colours can share a barcode, but here a code is one product's own.
                $known[$product->id] = [$product, $code !== '' && $uses[$code] === 1 && ! $bySku->has($code) ? $row : array_diff_key($row, ['sku' => 0])];
            } else {
                $new[$name] = $row;
            }
        }

        return compact('products', 'new', 'known', 'twice');
    }

    /** Two products can have the same name and colour: each row gets its own, the one with its price if there is one. */
    private function nearest(Collection $products, array $row, array $known): ?Product
    {
        $free = $products->reject(fn ($p) => isset($known[$p->id]));

        return $free->first(fn ($p) => in_array($row['price'], [$p->price, $p->sale_price], true)) ?? $free->first() ?? $products->first();
    }

    private function nameKey(string $title, ?string $variant): string
    {
        return InventoryColumns::key($title).'|'.InventoryColumns::key($variant);
    }

    /** What is different about a product the shop already has. Names and categories are left to the product page. */
    private function changes(Product $product, array $row, string $mode): array
    {
        if ($mode === self::FILL) {
            return array_filter([
                'cost' => $product->cost == 0 ? $row['cost'] ?? 0 : 0,
                'sku' => preg_match('/^MS\d{4,}$/', $product->sku ?? 'MS0000') ? $row['sku'] ?? null : null,
            ]);
        }

        $wanted = array_intersect_key($row, array_flip(['price', 'sale_price', 'cost', 'stock', 'low_stock', 'is_visible']));
        // The file has one price and the product two: nobody can tell which one it means.
        if ($product->sale_price !== null && ! isset($row['sale_price'])) {
            unset($wanted['price']);
        }

        return array_filter($wanted, fn ($value, $column) => $value !== $product->$column, ARRAY_FILTER_USE_BOTH);
    }

    private function change(array $known, string $mode): int
    {
        $changed = 0;
        $same = [];
        foreach ($known as [$product, $row]) {
            if (! $change = $this->changes($product, $row, $mode)) {
                continue;
            }
            $changed++;
            if (isset($change['stock'])) {
                $product->moveStock($change['stock'] - $product->stock, 'adjust', self::NOTE, belowZero: true);
                unset($change['stock']);
            }
            if ($change) {
                $same[json_encode($change)][] = $product->id;
            }
        }
        // Hundreds of products share a cost, so this is a query for each cost and not for each product.
        foreach ($same as $change => $ids) {
            foreach (array_chunk($ids, 500) as $some) {
                Product::query()->whereKey($some)->update(json_decode($change, true));
            }
        }

        return $changed;
    }

    private function add(array $new, Collection $products, bool $visible): void
    {
        $categories = $this->categories($new);
        $taken = $products->whereNotNull('sku')->mapWithKeys(fn ($p) => [mb_strtolower($p->sku) => true])->all();
        // A name such as «ទឹកអប់» can stand for several items: those are left as they are.
        $families = $products->filter(fn ($p) => $p->variant !== null)->groupBy(fn ($p) => InventoryColumns::key($p->title()));
        $group = fn ($p) => $p->group_id ?? $p->id;
        $several = $families->filter(fn ($siblings) => $siblings->map($group)->unique()->count() > 1);
        $families = $families->diffKeys($several);
        $next = (int) $products->max('id');
        $insert = $stocks = $joining = [];

        // The newest product comes first in every list, so the first row of the file is made last.
        foreach (array_reverse($new) as $row) {
            $sku = $this->freeSku($row['sku'] ?? sprintf('MS%04d', ++$next), $taken);
            $title = InventoryColumns::key($row['name']);
            $siblings = $families->get($title, collect());
            if (isset($row['variant']) && ! $several->has($title)) {
                $joining[$title][] = $sku;
            }
            $insert[] = [
                'category_id' => $categories[InventoryColumns::key($row['category'] ?? self::OTHER)],
                'name' => Product::fullName($row['name'], $row['variant'] ?? null),
                'variant' => $row['variant'] ?? null,
                'sku' => $sku,
                'cost' => $row['cost'] ?? 0,
                'price' => $row['price'],
                'sale_price' => $row['sale_price'] ?? null,
                'stock' => $stocks[$sku] = $this->firstStock($row),
                'low_stock' => $row['low_stock'] ?? 1,
                'images' => '[]',
                'is_visible' => $row['is_visible'] ?? $visible,
                'is_featured' => false,
                'promotion_id' => isset($row['variant']) ? $siblings->first()?->promotion_id : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        foreach (array_chunk($insert, 200) as $some) {
            Product::query()->insert($some);
        }

        $ids = [];
        foreach (array_chunk(array_column($insert, 'sku'), 500) as $some) {
            $ids += Product::query()->whereIn('sku', $some)->pluck('id', 'sku')->all();
        }
        $moves = collect($stocks)->filter()->map(fn ($stock, $sku) => [
            'product_id' => $ids[$sku], 'user_id' => auth()->id(), 'type' => 'in', 'quantity' => $stock, 'stock_after' => $stock,
            'note' => self::NOTE, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($moves->chunk(500) as $some) {
            StockMovement::query()->insert($some->values()->all());
        }

        // Rows with the same name are colours of one item, together with the ones the shop already has.
        foreach ($joining as $title => $skus) {
            $siblings = $families->get($title, collect());
            if ($siblings->count() + count($skus) > 1) {
                $mine = array_map(fn ($sku) => $ids[$sku], $skus);
                Product::query()->whereKey([...$mine, ...$siblings->whereNull('group_id')->pluck('id')])
                    ->update(['group_id' => $siblings->isEmpty() ? min($mine) : $group($siblings->first())]);
            }
        }
    }

    private function firstStock(array $row): int
    {
        return max(0, $row['stock'] ?? 0);
    }

    private function freeSku(string $sku, array &$taken): string
    {
        for ($try = $sku, $n = 2; isset($taken[mb_strtolower($try)]); $n++) {
            $try = mb_substr($sku, 0, 44)."-{$n}";
        }
        $taken[mb_strtolower($try)] = true;

        return $try;
    }

    private function missingCategories(array $new): Collection
    {
        $have = Category::query()->pluck('name')->map(InventoryColumns::key(...))->flip();

        return collect($new)->map(fn ($row) => $row['category'] ?? self::OTHER)->unique(InventoryColumns::key(...))->reject(fn ($name) => $have->has(InventoryColumns::key($name)));
    }

    /** @return array<string, int> */
    private function categories(array $new): array
    {
        $order = (int) Category::query()->max('sort_order');
        foreach ($this->missingCategories($new) as $name) {
            Category::query()->create(['name' => $name, 'icon' => 'other', 'sort_order' => ++$order]);
        }

        return Category::query()->get()->mapWithKeys(fn ($c) => [InventoryColumns::key($c->name) => $c->id])->all();
    }
}
