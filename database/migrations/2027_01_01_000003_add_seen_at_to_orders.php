<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When someone of the shop first looked at the order, or stopped its sound. Then it rings nowhere any more. */
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dateTime('seen_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('seen_at'));
    }
};
