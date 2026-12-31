<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A customer's own discount in percent, and what it took off an order from the website. */
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->decimal('discount', 5, 2)->default(0));
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('discount'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['discount_percent', 'discount']));
    }
};
