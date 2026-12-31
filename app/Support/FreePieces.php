<?php

namespace App\Support;

/**
 * "Buy X, get Y free" counts the pieces of one item, whatever their colours: of every X + Y, Y are free. Who takes
 * more than X but not yet all Y gets free what they took. When colours differ in price, the cheapest pieces are the
 * free ones. resources/js/promo.js counts the same way in both carts.
 */
class FreePieces
{
    /**
     * @param  array<int, array{family: int, price: float, quantity: int, buy: int, free: int}>  $lines  by product id, only items on such a promotion
     * @return array<int, int> free pieces by product id
     */
    public static function count(array $lines): array
    {
        $free = [];
        foreach (collect($lines)->map(fn ($line, $id) => $line + ['id' => $id])->groupBy('family') as $family) {
            ['buy' => $buy, 'free' => $get] = $family->first();
            $pieces = $family->sum('quantity');
            $left = intdiv($pieces, $buy + $get) * $get + max(0, $pieces % ($buy + $get) - $buy);
            foreach ($family->sortBy([['price', 'asc'], ['id', 'asc']]) as $line) {
                $free[$line['id']] = min($left, $line['quantity']);
                $left -= $free[$line['id']];
            }
        }

        return $free;
    }
}
