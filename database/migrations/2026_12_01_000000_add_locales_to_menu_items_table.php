<?php

use Illuminate\Support\Facades\DB;
use Versioon\MenuBuilder\MenuBuilder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up()
    {
        $tableName = MenuBuilder::getMenuItemsTableName();

        Schema::table($tableName, function (Blueprint $table) {
            $table->json('locales')->nullable();
            $table->json('translations')->nullable();
        });

        foreach (DB::table($tableName)->distinct()->pluck('locale') as $locale) {
            DB::table($tableName)->where('locale', $locale)->update(['locales' => json_encode([$locale])]);
        }

        Schema::dropColumns($tableName, ['locale']);
    }

    /**
     * Items that are in multiple locales are only kept in the first one.
     */
    public function down()
    {
        $tableName = MenuBuilder::getMenuItemsTableName();

        Schema::table($tableName, fn (Blueprint $table) => $table->string('locale')->default(''));

        foreach (DB::table($tableName)->get(['id', 'locales']) as $item) {
            $locale = json_decode($item->locales ?? '[]', true)[0] ?? '';
            DB::table($tableName)->where('id', $item->id)->update(['locale' => $locale]);
        }

        Schema::dropColumns($tableName, ['locales', 'translations']);
    }
};
