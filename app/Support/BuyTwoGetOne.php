<?php

namespace App\Support;

/**
 * Of an item on this promotion every third piece is free, whatever its colours. When colours differ in price,
 * the cheapest pieces are the free ones. resources/js/promo.js counts the same way in both carts.
 */
class BuyTwoGetOne
{
    /**
     * @param  array<int, array{family: int, price: float, quantity: int}>  $lines  by product id, only items on the promotion
     * @return array<int, int> free pieces by product id
     */
    public static function free(array $lines): array
    {
        $free = [];
        foreach (collect($lines)->map(fn ($line, $id) => $line + ['id' => $id])->groupBy('family') as $family) {
            $left = intdiv($family->sum('quantity'), 3);
            foreach ($family->sortBy([['price', 'asc'], ['id', 'asc']]) as $line) {
                $free[$line['id']] = min($left, $line['quantity']);
                $left -= $free[$line['id']];
            }
        }

        return $free;
    }
}
