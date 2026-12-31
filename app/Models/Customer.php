<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'note', 'discount'];

    protected $attributes = ['discount' => 0];

    protected function casts(): array
    {
        return ['discount' => 'float']; // percent
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** The customer with a discount whose name and phone number are both these, however they are typed. */
    public static function withDiscount(string $name, string $phone): ?self
    {
        [$name, $phone] = [self::plainName($name), self::plainPhone($phone)];
        if ($name === '' || $phone === '') {
            return null;
        }

        return self::query()->where('discount', '>', 0)->whereNotNull('phone')->orderByDesc('discount')->get()
            ->first(fn (self $customer) => self::plainPhone($customer->phone) === $phone && self::plainName($customer->name) === $name);
    }

    /** Khmer is written with and without spaces, some of them invisible. */
    private static function plainName(string $name): string
    {
        return mb_strtolower(preg_replace('/[\s\x{200B}-\x{200D}]+/u', '', $name));
    }

    /** 012 345 678, +855 12 345 678 and 12345678 are one number. A number with another country's code is only itself. */
    private static function plainPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '855') && strlen($digits) >= 11) {
            $digits = substr($digits, 3);
        } elseif (preg_match('/^\s*\+\s*[1-9]/', $phone)) {
            return '+'.$digits;
        }

        return ltrim($digits, '0');
    }
}
