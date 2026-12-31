<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Orders from the website. One becomes a sale only when staff accept it, so reports and stock stay true. */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 20)->nullable()->unique();
            $table->uuid('request_key')->unique(); // made by the browser: a second tap is not a second order
            $table->string('status', 20)->default('new')->index(); // new | done | cancelled
            $table->string('name', 100);
            $table->string('phone', 30);
            $table->string('area', 20); // siem_reap | province
            $table->string('address');
            $table->string('payment', 20); // transfer | cod
            $table->decimal('subtotal', 10, 2);
            $table->decimal('delivery_fee', 10, 2)->nullable(); // empty: the shop tells the customer
            $table->decimal('total', 10, 2);
            $table->string('note')->nullable();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who accepted or cancelled it
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->decimal('unit_price', 10, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 10, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
