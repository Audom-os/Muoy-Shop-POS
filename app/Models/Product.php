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
        'low_stock', 'images', 'is_visible', 'is_featured', 'promotion_id',
    ];

    protected $attributes = ['stock' => 0, 'low_stock' => 3];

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
            'promotion_id' => 'integer', // the same for every colour of an item
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** The promotion this item is on now. */
    public function promo(): ?Promotion
    {
        return $this->promotion?->is_active ? $this->promotion : null;
    }

    public function scopeOnPromotion(Builder $query): void
    {
        $query->whereRelation('promotion', 'is_active', true);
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
     * $hidden: also counts what is not on the website, for the shop's own list.
     */
    public static function onePerGroup(Builder $matching, bool $hidden = false): Builder
    {
        $ranked = $matching->toBase()->selectRaw(
            'id AS pick_id, ROW_NUMBER() OVER (PARTITION BY COALESCE(group_id, id) ORDER BY CASE WHEN stock > 0 THEN 0 ELSE 1 END, id DESC) AS place'
        );
        // The same as sellingPrice().
        $price = 'CASE WHEN promotions.percent_off IS NOT NULL AND (sale_price IS NULL OR price * (100 - promotions.percent_off) / 100 < sale_price)
            THEN ROUND(price * (100 - promotions.percent_off) / 100, 2) ELSE COALESCE(sale_price, price) END';
        $families = self::query()->toBase()->when(! $hidden, fn ($q) => $q->where('is_visible', true))
            ->leftJoin('promotions', fn ($join) => $join->on('promotions.id', 'products.promotion_id')->where('promotions.is_active', true))
            ->selectRaw("COALESCE(group_id, products.id) AS family_id, MAX(products.id) AS newest_id, COUNT(*) AS options_count, MIN({$price}) AS lowest, MAX({$price}) AS highest")
            ->groupByRaw('COALESCE(group_id, products.id)');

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

    /** Without a promotion: what customers pay who have a discount of their own. */
    public function usualPrice(): float
    {
        return $this->sale_price ?? $this->price;
    }

    /** A percentage off is taken from the usual price. With a sale price as well, the lower of the two counts. */
    public function sellingPrice(): float
    {
        $price = $this->usualPrice();
        $percent = $this->promo()?->percent_off;

        return $percent === null ? $price : min($price, round($this->price * (100 - $percent) / 100, 2));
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
            'sale_price' => $this->sellingPrice() < $this->price ? $this->sellingPrice() : null,
            'usual_price' => $this->usualPrice(),
            'images' => $this->images ?? [],
            'in_stock' => $this->stock > 0,
            'promo' => $this->promo()?->rule(),
            'category' => ['id' => $this->category->id, 'name' => $this->category->name, 'icon' => $this->category->icon],
        ];
    }
}
