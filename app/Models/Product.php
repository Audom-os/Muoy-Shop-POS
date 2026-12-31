<?php

namespace App\Models;

use App\Exceptions\OutOfStockException;
use App\Models\Concerns\HidesCostFromStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    use HidesCostFromStaff;

    // Stock is left out on purpose: it only changes through moveStock().
    protected $fillable = [
        'category_id', 'name', 'variant', 'sku', 'description', 'cost', 'price', 'sale_price',
        'low_stock', 'images', 'is_visible', 'is_featured', 'buy2get1',
    ];

    protected $attributes = ['stock' => 0, 'low_stock' => 3, 'buy2get1' => false];

    protected function casts(): array
    {
        return [
            'cost' => 'float',
            'price' => 'float',
            'sale_price' => 'float',
            'stock' => 'integer',
            'low_stock' => 'integer',
            'images' => 'array',
            'is_visible' => 'boolean',
            'is_featured' => 'boolean',
            'buy2get1' => 'boolean', // the same for every colour of an item
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        if ($term !== null && $term !== '') {
            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%"));
        }
    }

    /**
     * One row per item: colours of the same item (same group_id) become a single
     * product. The filters already on $matching pick which colour is shown,
     * preferring one that is in stock. Adds newest_id, lowest, highest and options_count.
     */
    public static function onePerGroup(Builder $matching): Builder
    {
        $ranked = $matching->toBase()->selectRaw(
            'id AS pick_id, ROW_NUMBER() OVER (PARTITION BY COALESCE(group_id, id) ORDER BY CASE WHEN stock > 0 THEN 0 ELSE 1 END, id DESC) AS place'
        );
        $families = self::query()->toBase()->where('is_visible', true)->selectRaw(
            'COALESCE(group_id, id) AS family_id, MAX(id) AS newest_id, COUNT(*) AS options_count,
            MIN(COALESCE(sale_price, price)) AS lowest, MAX(COALESCE(sale_price, price)) AS highest'
        )->groupByRaw('COALESCE(group_id, id)');

        return self::query()
            ->select('products.*', 'families.newest_id', 'families.options_count', 'families.lowest', 'families.highest')
            ->joinSub($ranked, 'ranked', fn ($join) => $join->on('ranked.pick_id', 'products.id')->where('ranked.place', 1))
            ->joinSub($families, 'families', fn ($join) => $join->whereRaw('families.family_id = COALESCE(products.group_id, products.id)'));
    }

    /** This product and its other colours, in the order they were added to the shop list. */
    public function colours(): Builder
    {
        return self::query()->orderByDesc('id')
            ->where(fn (Builder $q) => $q->whereKey($this->id)
                ->when($this->group_id, fn ($q, $group) => $q->orWhere('group_id', $group)));
    }

    /** Makes this product one more colour of $other. */
    public function joinGroupOf(self $other): void
    {
        if ($other->group_id === null) {
            $other->group_id = $other->id;
            $other->save();
        }
        $this->group_id = $other->group_id;
    }

    /** The name without its colour: names are written «title – colour». */
    public function title(): string
    {
        return $this->variant ? Str::chopEnd($this->name, " – {$this->variant}") : $this->name;
    }

    public static function fullName(string $title, ?string $variant): string
    {
        return $variant ? "{$title} – {$variant}" : $title;
    }

    public function sellingPrice(): float
    {
        return $this->sale_price ?? $this->price;
    }

    /**
     * Change stock and write the history line. Call inside a transaction,
     * on a row fetched with lockForUpdate(). Taking more than there is fails,
     * unless $belowZero says the shop really handed the goods over.
     */
    public function moveStock(int $quantity, string $type, ?string $note = null, bool $belowZero = false): void
    {
        $after = $this->stock + $quantity;

        if ($quantity < 0 && $after < 0 && ! $belowZero) {
            $left = max(0, $this->stock);
            throw new OutOfStockException("«{$this->name}» នៅសល់តែ {$left} ក្នុងស្តុក");
        }

        $this->stock = $after;
        $this->save();

        $this->stockMovements()->create([
            'user_id' => auth()->id(),
            'type' => $type,
            'quantity' => $quantity,
            'stock_after' => $after,
            'note' => $note,
        ]);
    }

    /** What a website visitor may see. Never add cost or exact stock here. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'title' => $this->title(),
            'variant' => $this->variant,
            'sku' => $this->sku,
            'description' => $this->description,
            'price' => $this->price,
            'sale_price' => $this->sale_price,
            'images' => $this->images ?? [],
            'in_stock' => $this->stock > 0,
            'buy2get1' => $this->buy2get1,
            'family' => $this->group_id ?? $this->id,
            'category' => ['id' => $this->category->id, 'name' => $this->category->name, 'icon' => $this->category->icon],
        ];
    }
}
