<?php

use Illuminate\Support\Facades\DB;
use Versioon\MenuBuilder\MenuBuilder;
use Illuminate\Database\Migrations\Migration;

/**
 * The package's menu item types were moved from the Outl1ne namespace to Versioon.
 */
return new class extends Migration
{
    public function up()
    {
        $this->renameNamespace('Outl1ne\\MenuBuilder\\', 'Versioon\\MenuBuilder\\');
    }

    public function down()
    {
        $this->renameNamespace('Versioon\\MenuBuilder\\', 'Outl1ne\\MenuBuilder\\');
    }

    protected function renameNamespace(string $from, string $to)
    {
        $tableName = MenuBuilder::getMenuItemsTableName();

        foreach (DB::table($tableName)->distinct()->pluck('class') as $class) {
            if (!str_starts_with((string) $class, $from)) continue;

            DB::table($tableName)->where('class', $class)->update(['class' => $to . substr($class, strlen($from))]);
        }
    }
};
