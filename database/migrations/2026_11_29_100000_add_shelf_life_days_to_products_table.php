<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many days a bottle keeps in the fridge, for the "best before" date on
 * the bottle label. Matcha and coffee with milk: 3 days; the cold brew
 * Americanos keep a day longer (recipe book: H+4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedTinyInteger('shelf_life_days')->default(3)->after('allow_extra_matcha');
        });

        DB::table('products')
            ->whereIn('name', ['Classic Cold Brew Americano', 'Apple Cold Brew Americano'])
            ->update(['shelf_life_days' => 4]);
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('shelf_life_days'));
    }
};
