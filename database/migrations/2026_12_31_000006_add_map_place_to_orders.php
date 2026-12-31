<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where the customer put the pin on the map, and whether Grab brings the order there. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery', 20)->nullable(); // grab, or empty: the shop arranges it
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->decimal('distance_km', 5, 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['delivery', 'latitude', 'longitude', 'distance_km']));
    }
};
