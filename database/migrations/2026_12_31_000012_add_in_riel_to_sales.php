<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Paid in riel: the invoice then shows riel only, at the exchange_rate of that day.
    public function up(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->boolean('in_riel')->default(false));
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('in_riel'));
    }
};
