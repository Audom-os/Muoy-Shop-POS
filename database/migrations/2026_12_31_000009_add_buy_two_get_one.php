<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Items sold as "buy 2, get 1 free", and how many pieces of a line were free. */
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('buy2get1')->default(false));
        foreach (['sale_items', 'order_items'] as $lines) {
            Schema::table($lines, fn (Blueprint $table) => $table->unsignedInteger('free_quantity')->default(0));
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('buy2get1'));
        foreach (['sale_items', 'order_items'] as $lines) {
            Schema::table($lines, fn (Blueprint $table) => $table->dropColumn('free_quantity'));
        }
    }
};
