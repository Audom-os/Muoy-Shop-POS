<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Promotions that the shop makes itself. "Buy 2, get 1 free", so far a tick on each product, becomes the first one. */
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            // Either pieces for free, or a percentage off the price.
            $table->unsignedSmallInteger('buy')->nullable();
            $table->unsignedSmallInteger('free')->nullable();
            $table->decimal('percent_off', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('products', fn (Blueprint $table) => $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete());

        $id = DB::table('promotions')->insertGetId(['name' => 'ទិញ 2 ថែម 1', 'buy' => 2, 'free' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('products')->where('buy2get1', true)->update(['promotion_id' => $id]);
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('promotion_id'));
        Schema::dropIfExists('promotions');
    }
};
