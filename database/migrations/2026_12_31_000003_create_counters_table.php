<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The shop's own numbering. Ids cannot be used for it: TiDB sometimes skips thousands of them. */
    public function up(): void
    {
        Schema::create('counters', function (Blueprint $table) {
            $table->string('name', 20)->primary();
            $table->unsignedBigInteger('value');
        });

        foreach (['INV' => ['sales', 'invoice_no'], 'ORD' => ['orders', 'order_no']] as $name => [$table, $column]) {
            $last = 0;
            $numbers = DB::table($table)->whereNotNull($column)->pluck($column)->map(fn ($no) => (int) substr($no, 4))->sort();
            foreach ($numbers as $number) {
                // A gap this big is a skip by the database, not something the shop sold.
                if ($number - $last >= 1000) {
                    break;
                }
                $last = $number;
            }
            DB::table('counters')->insert(['name' => $name, 'value' => $last]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('counters');
    }
};
