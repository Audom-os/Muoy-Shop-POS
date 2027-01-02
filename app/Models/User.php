<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'permissions', 'is_active'])]
#[Hidden(['password', 'remember_token', 'telegram_chat_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** owner: everything. staff: selling, plus the permissions ticked for that account. */
    public const ROLES = ['owner', 'staff'];

    /**
     * What an owner may tick for a staff account (explained in resources/js/format.js).
     * Accounts themselves are not on the list, or staff could give themselves the rest.
     */
    public const PERMISSIONS = [
        'reports', 'cost', 'products', 'stock', 'payment_edit', 'sales_cancel', 'customers_edit', 'customers_delete', 'expenses', 'settings',
    ];

    protected $attributes = ['role' => 'staff', 'is_active' => true, 'permissions' => '["customers_edit","payment_edit"]'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'permissions' => 'array',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /** True when the account has at least one of these permissions. */
    public function allows(string ...$permissions): bool
    {
        return $this->isOwner() || array_intersect($permissions, $this->permissions ?? []) !== [];
    }

    /** Ends every open session and "remember me" cookie of this account. */
    public function signOutEverywhere(?string $exceptSession = null): void
    {
        $this->setRememberToken(Str::random(60));
        $this->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $this->id)
                ->when($exceptSession, fn ($q) => $q->where('id', '!=', $exceptSession))->delete();
        }
    }
}
