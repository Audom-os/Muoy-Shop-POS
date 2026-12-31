<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Invoice and order numbers that follow each other. Call inside the transaction that saves the row. */
class Numbering
{
    /** For example next('INV', 'sales', 'invoice_no') gives INV-00028. */
    public static function next(string $prefix, string $table, string $column): string
    {
        do {
            // The update locks the counter until the transaction ends, so two sales never get the same number.
            DB::table('counters')->where('name', $prefix)->increment('value');
            $number = sprintf('%s-%05d', $prefix, DB::table('counters')->where('name', $prefix)->value('value'));
        } while (DB::table($table)->where($column, $number)->exists());

        return $number;
    }
}
