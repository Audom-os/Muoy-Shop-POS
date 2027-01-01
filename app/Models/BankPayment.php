<?php

namespace App\Models;

use App\Support\Khqr;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Money that arrived at ABA, as its message in Telegram says. One payment belongs to one sale at most. */
class BankPayment extends Model
{
    /** How long before a sale its money can have come in, when nobody pointed at it. */
    public const MINUTES = 15;

    protected $fillable = ['trx_id', 'apv', 'currency', 'amount', 'payer', 'paid_at', 'sale_id'];

    protected $appends = ['money'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }

    /** "$6.00" or "24,600 ៛" */
    public function getMoneyAttribute(): string
    {
        return $this->currency === 'KHR' ? number_format($this->amount).' ៛' : '$'.number_format($this->amount / 100, 2);
    }

    /** Not used for a sale yet, and exactly what a KHQR code for this many dollars asks for. */
    public function scopeFree(Builder $query, float $usd, bool $inRiel): void
    {
        $query->whereNull('sale_id')->where(self::asked($usd, $inRiel))->orderBy('paid_at')->orderBy('id');
    }

    /** What the code asks for, written like the columns here. */
    public static function asked(float $usd, bool $inRiel): array
    {
        return $inRiel ? ['currency' => 'KHR', 'amount' => Khqr::riel($usd)] : ['currency' => 'USD', 'amount' => (int) round($usd * 100)];
    }

    /**
     * Ties a new sale to its money. $id: the payment the till saw arrive; it must still be free and exactly right.
     * Without one the oldest that fits is taken, if there is any, so that it does not count for the next customer.
     * $until: for a sale that is only written down now. Its goods are long gone, so it is never refused.
     */
    public static function claim(Sale $sale, float $usd, ?int $id, Carbon $since, ?Carbon $until = null): void
    {
        $payment = self::query()->free($usd, $sale->in_riel)->lockForUpdate()
            ->when($id, fn ($q) => $q->whereKey($id), fn ($q) => $q->where('paid_at', '>=', $since)->when($until, fn ($q) => $q->where('paid_at', '<=', $until)))->first();
        if ($id && ! $payment && ! $until) {
            throw ValidationException::withMessages(['bank_payment_id' => 'ប្រាក់នេះបានប្រើសម្រាប់ការលក់ផ្សេងរួចហើយ']);
        }
        $payment?->update(['sale_id' => $sale->id]);
    }
}
