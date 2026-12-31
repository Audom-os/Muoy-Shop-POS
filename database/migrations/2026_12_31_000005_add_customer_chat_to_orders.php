<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The shop's own Telegram chat with the customer, so that accepting an order can answer there. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('telegram_chat_id', 32)->nullable();
            $table->string('telegram_connection', 191)->nullable(); // lets the bot write as the shop's account
            $table->timestamp('customer_told_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['telegram_chat_id', 'telegram_connection', 'customer_told_at']));
    }
};
