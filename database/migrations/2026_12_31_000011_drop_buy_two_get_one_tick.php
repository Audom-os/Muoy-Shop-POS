<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Online this runs once the new code is out, because the code before it still reads the column. */
    public function up(): void
    {
        $first = DB::table('promotions')->where(['buy' => 2, 'free' => 1])->orderBy('id')->value('id');
        if ($first) {
            DB::table('products')->where('buy2get1', true)->whereNull('promotion_id')->update(['promotion_id' => $first]);
        }
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('buy2get1'));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('buy2get1')->default(false));
    }
};
