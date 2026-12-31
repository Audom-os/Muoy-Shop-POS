<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the customer last had the KHQR code of the order on the website's screen. */
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dateTime('khqr_shown_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('khqr_shown_at'));
    }
};
