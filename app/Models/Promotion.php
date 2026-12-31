<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Made by the shop: either "buy X, get Y free" (buy, free) or a percentage off (percent_off). */
class Promotion extends Model
{
    protected $fillable = ['name', 'buy', 'free', 'percent_off', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['buy' => 'integer', 'free' => 'integer', 'percent_off' => 'float', 'is_active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** What the carts and badges need to know. */
    public function rule(): array
    {
        return $this->only(['name', 'buy', 'free', 'percent_off']);
    }
}
