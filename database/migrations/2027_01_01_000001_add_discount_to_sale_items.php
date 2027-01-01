<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What was taken off this item alone. It is part of the discount of the whole sale. */
    public function up(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->decimal('discount', 10, 2)->default(0));
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('discount'));
    }
};
