<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Colours of one item share a group_id. Each colour stays its own product, with its own stock and code.
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->index();
            $table->string('variant', 100)->nullable();
        });

        // Products imported from Zobaze: source_id is "item|colour" and the name is "item – colour".
        $products = DB::table('products')->whereNotNull('source_id')->orderBy('id')->get(['id', 'name', 'source_id']);
        DB::transaction(function () use ($products) {
            foreach ($products->groupBy(fn ($p) => strtok($p->source_id, '|')) as $colours) {
                foreach ($colours as $p) {
                    DB::table('products')->where('id', $p->id)->update([
                        'group_id' => $colours->count() > 1 ? $colours[0]->id : null,
                        'variant' => explode(' – ', $p->name, 2)[1] ?? null,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn(['group_id', 'variant']);
        });
    }
};
