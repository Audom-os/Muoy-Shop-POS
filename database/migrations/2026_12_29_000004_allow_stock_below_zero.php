<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The POS may sell goods the shop has in hand but has not entered yet.
    public function up(): void
    {
        $this->columns(unsigned: false);
    }

    public function down(): void
    {
        $this->columns(unsigned: true);
    }

    private function columns(bool $unsigned): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return; // SQLite integers always allow negative numbers.
        }

        Schema::table('products', fn (Blueprint $table) => $table->integer('stock', unsigned: $unsigned)->default(0)->change());
        Schema::table('stock_movements', fn (Blueprint $table) => $table->integer('stock_after', unsigned: $unsigned)->change());
    }
};
