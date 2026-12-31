<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Money that ABA said has arrived, read from its messages in the shop's Telegram group. */
    public function up(): void
    {
        Schema::create('bank_payments', function (Blueprint $table) {
            $table->id();
            $table->string('trx_id', 40)->unique();
            $table->string('apv', 20)->nullable();
            $table->string('currency', 3); // USD or KHR
            $table->unsignedBigInteger('amount'); // in cents, or in riel
            $table->string('payer', 150)->nullable();
            $table->dateTime('paid_at')->index();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_payments');
    }
};
