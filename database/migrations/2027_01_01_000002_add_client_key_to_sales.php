<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The POS finishes a sale on the device and sends it when it can, perhaps more than once.
     * client_key: the sale's own name, so that it is only written once. offline_no: the number on a receipt printed before the invoice had one.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->uuid('client_key')->nullable()->unique();
            $table->string('offline_no', 20)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['client_key']);
            $table->dropIndex(['offline_no']);
            $table->dropColumn(['client_key', 'offline_no']);
        });
    }
};
