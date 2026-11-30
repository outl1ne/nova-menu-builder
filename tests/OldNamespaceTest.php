<?php

namespace Versioon\MenuBuilder\Tests;

use Versioon\MenuBuilder\MenuBuilder;
use Versioon\MenuBuilder\Models\Menu;
use Versioon\MenuBuilder\Models\MenuItem;
use Versioon\MenuBuilder\MenuItemTypes\MenuItemTextType;

class OldNamespaceTest extends TestCase
{
    public function test_old_class_names_are_aliases()
    {
        $this->app['config']->set('nova-menu.menu_item_types', ['Outl1ne\\MenuBuilder\\MenuItemTypes\\MenuItemTextType', 'App\\Removed']);

        $this->assertInstanceOf('Outl1ne\\MenuBuilder\\Models\\Menu', new Menu);
        $this->assertSame([MenuItemTextType::class, 'App\\Removed'], MenuBuilder::getMenuItemTypesOf(null));
    }

    public function test_migration_renames_types_of_items()
    {
        $menu = Menu::create(['name' => 'Main', 'slug' => 'main']);
        $old = MenuItem::forceCreate(['menu_id' => $menu->id, 'name' => 'A', 'order' => 1, 'class' => 'Outl1ne\\MenuBuilder\\MenuItemTypes\\MenuItemTextType']);
        $custom = MenuItem::forceCreate(['menu_id' => $menu->id, 'name' => 'B', 'order' => 2, 'class' => 'App\\Outl1ne\\MenuBuilder\\Type']);
        $migration = require __DIR__ . '/../database/migrations/2026_12_01_000001_rename_namespace_of_menu_item_types.php';

        $migration->up();
        $this->assertSame(MenuItemTextType::class, $old->fresh()->class);
        $this->assertSame('App\\Outl1ne\\MenuBuilder\\Type', $custom->fresh()->class);

        $migration->down();
        $this->assertSame('Outl1ne\\MenuBuilder\\MenuItemTypes\\MenuItemTextType', $old->fresh()->class);
    }
}
