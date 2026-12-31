<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // What the customer handed over at the till, so a receipt can be printed again later.
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('received_usd', 10, 2)->nullable();
            $table->unsignedBigInteger('received_khr')->nullable();
            $table->unsignedInteger('exchange_rate')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['received_usd', 'received_khr', 'exchange_rate']);
        });
    }
};
