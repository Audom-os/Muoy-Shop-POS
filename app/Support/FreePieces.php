<?php

namespace App\Support;

/**
 * "Buy X, get Y free" counts the pieces of one category that are on the same promotion, whatever the items: of every
 * X + Y, Y are free. Who takes more than X but not yet all Y gets free what they took. The cheapest pieces are the free
 * ones. resources/js/promo.js counts the same way in both carts.
 */
class FreePieces
{
    /**
     * @param  array<int, array{group: string, price: float, quantity: int, buy: int, free: int}>  $lines  by product id, only items on such a promotion
     * @return array<int, int> free pieces by product id
     */
    public static function count(array $lines): array
    {
        $free = [];
        foreach (collect($lines)->map(fn ($line, $id) => $line + ['id' => $id])->groupBy('group') as $group) {
            ['buy' => $buy, 'free' => $get] = $group->first();
            $pieces = $group->sum('quantity');
            $left = intdiv($pieces, $buy + $get) * $get + max(0, $pieces % ($buy + $get) - $buy);
            foreach ($group->sortBy([['price', 'asc'], ['id', 'asc']]) as $line) {
                $free[$line['id']] = min($left, $line['quantity']);
                $left -= $free[$line['id']];
            }
        }

        return $free;
    }
}
