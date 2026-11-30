<?php

namespace Outl1ne\MenuBuilder\Tests;

use Outl1ne\MenuBuilder\Models\Menu;
use Outl1ne\MenuBuilder\Models\MenuItem;
use Illuminate\Validation\ValidationException;
use Outl1ne\MenuBuilder\Nova\Fields\MenuBuilderField;
use Outl1ne\MenuBuilder\MenuItemTypes\MenuItemTextType;
use Outl1ne\MenuBuilder\MenuItemTypes\MenuItemStaticURLType;

class SyncMenuItemsTest extends TestCase
{
    private $menu;

    public function setUp(): void
    {
        parent::setUp();

        $this->menu = Menu::create(['name' => 'Main', 'slug' => 'main']);
    }

    public function test_it_saves_staged_changes()
    {
        $home = $this->createItem('Home', ['enabled' => false, 'data' => ['icon' => 'house']]);
        $shop = $this->createItem('Shop');
        $shoes = $this->createItem('Shoes', ['parent_id' => $shop->id]);
        $sneakers = $this->createItem('Sneakers', ['parent_id' => $shoes->id]);
        $sale = $this->createItem('Sale', ['parent_id' => $shop->id]);
        $hidden = $this->createItem('Hidden', ['class' => 'App\\Removed', 'order' => 9]);

        $this->sync([
            'items' => [
                // Moved out of a deleted parent and to the front
                ['id' => $sale->id, 'children' => [
                    ['id' => null, 'changes' => $this->changes('New', ['data->icon' => 'star']), 'children' => []],
                ]],
                // Changed after being duplicated
                ['id' => $home->id, 'changes' => $this->changes('Start'), 'children' => []],
                ['id' => null, 'source_id' => $home->id, 'children' => []],
                // Duplicate of an item that gets deleted
                ['id' => null, 'source_id' => $shoes->id, 'children' => []],
            ],
            'deleted' => [$shop->id, $shoes->id, $sneakers->id],
        ]);

        $this->assertSame([
            ['Sale', [['New', []]]],
            ['Start', []],
            ['Home', []],
            ['Shoes', []],
            ['Hidden', []],
        ], $this->tree());

        $this->assertNull(MenuItem::find($sneakers->id));
        $this->assertNotNull(MenuItem::find($hidden->id));
        $this->assertSame(['icon' => 'star'], MenuItem::firstWhere('name', 'New')->data);
        $this->assertSame([], $home->fresh()->data);

        $copy = MenuItem::firstWhere('name', 'Home');
        $this->assertNotSame($home->id, $copy->id);
        $this->assertEmpty($copy->enabled);
        $this->assertSame(['icon' => 'house'], $copy->data);
    }

    public function test_it_copies_items_deleted_from_another_locale_and_leaves_unsent_locales_alone()
    {
        $en = $this->createItem('Home');
        $de = $this->createItem('Start', ['locale' => 'de']);

        (new MenuBuilderField('', 'menu_items'))->syncMenuItems($this->menu, [
            'en' => ['items' => [], 'deleted' => [$en->id]],
            'fr' => ['items' => [['id' => null, 'source_id' => $en->id, 'children' => []]], 'deleted' => []],
        ]);

        $this->assertNull(MenuItem::find($en->id));
        $this->assertSame('fr', MenuItem::firstWhere('name', 'Home')->locale);
        $this->assertNotNull($de->fresh());
    }

    public function test_duplicates_only_keep_fillable_attributes_but_copies_keep_everything()
    {
        \Illuminate\Support\Facades\Schema::table((new MenuItem)->getTable(), fn ($table) => $table->integer('copy_of')->nullable());

        $item = $this->createItem('Home', ['value' => 'x', 'data' => ['icon' => 'house']]);
        $item->forceFill(['copy_of' => 7, 'nestable' => false])->save();
        $copy = ['id' => null, 'source_id' => $item->id, 'children' => []];

        (new MenuBuilderField('', 'menu_items'))->syncMenuItems($this->menu, [
            'en' => ['items' => [['id' => $item->id, 'children' => []], $copy], 'deleted' => []],
            'de' => ['items' => [$copy], 'deleted' => []],
        ]);

        $duplicate = MenuItem::where('locale', 'en')->where('id', '!=', $item->id)->first();
        $this->assertNull($duplicate->copy_of);
        $this->assertEquals(0, $duplicate->nestable);
        $this->assertSame(['x', ['icon' => 'house']], [$duplicate->value, $duplicate->data]);

        $this->assertEquals(7, MenuItem::firstWhere('locale', 'de')->copy_of);
        $this->assertEquals(7, $item->fresh()->copy_of);
    }

    public function test_it_rejects_items_of_another_menu()
    {
        $other = Menu::create(['name' => 'Other', 'slug' => 'other']);
        $foreign = $this->createItem('Foreign', ['menu_id' => $other->id]);

        // Deleting is a no-op
        $this->sync(['items' => [], 'deleted' => [$foreign->id]]);
        $this->assertNotNull($foreign->fresh());

        $this->expectException(ValidationException::class);
        $this->sync(['items' => [['id' => $foreign->id, 'children' => []]], 'deleted' => []]);
    }

    public function test_it_rejects_missing_sources()
    {
        $this->expectException(ValidationException::class);
        $this->sync(['items' => [['id' => null, 'source_id' => 999, 'children' => []]], 'deleted' => []]);
    }

    public function test_it_validates_changes_and_ignores_protected_attributes()
    {
        $item = $this->createItem('Home');
        $other = Menu::create(['name' => 'Other', 'slug' => 'other']);

        $this->sync([
            'items' => [['id' => $item->id, 'changes' => $this->changes('Home', [
                'id' => 999, 'parent_id' => 999, 'order' => 999, 'menu_id' => $other->id, 'locale' => 'fr',
            ]), 'children' => []]],
            'deleted' => [],
        ]);

        $this->assertSame([['Home', []]], $this->tree());

        try {
            $this->sync(['items' => [
                ['id' => null, 'changes' => $this->changes('Link', ['class' => MenuItemStaticURLType::class]), 'children' => []],
            ], 'deleted' => []]);
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertStringStartsWith('Link: ', $e->errors()['menu_items'][0]);
        }
    }

    public function test_preview_validates_without_saving()
    {
        $item = $this->createItem('Home');
        $payload = $this->changes('Start', ['menu_id' => $this->menu->id, 'locale' => 'en', 'data->icon' => 'star']);

        $this->app['config']->set('nova-menu.menu_item_types', [MenuItemTextType::class]);
        $this->withoutMiddleware();
        \Illuminate\Support\Facades\Gate::define('viewNova', fn ($user = null) => true);

        $this->postJson("/nova-vendor/nova-menu/items/{$item->id}/preview", $payload)
            ->assertOk()
            ->assertJsonPath('item.id', $item->id)
            ->assertJsonPath('item.name', 'Start')
            ->assertJsonPath('item.data.icon', 'star')
            ->assertJsonPath('changes', $payload);

        $this->postJson('/nova-vendor/nova-menu/items/preview', $payload)
            ->assertOk()
            ->assertJsonMissingPath('item.id')
            ->assertJsonPath('item.enabledClass', 'enabled')
            ->assertJsonPath('item.nestable', true);

        $this->postJson('/nova-vendor/nova-menu/items/preview', ['name' => ''] + $payload)->assertJsonValidationErrors('name');
        $this->postJson('/nova-vendor/nova-menu/items/preview', ['class' => ''] + $payload)->assertJsonValidationErrors('class');

        $this->assertSame([['Home', []]], $this->tree());
    }

    private function createItem(string $name, array $attributes = [])
    {
        return MenuItem::create(array_merge([
            'menu_id' => $this->menu->id,
            'locale' => 'en',
            'name' => $name,
            'class' => MenuItemTextType::class,
            'order' => 1,
            'enabled' => true,
        ], $attributes));
    }

    private function changes(string $name, array $attributes = [])
    {
        return array_merge([
            'name' => $name,
            'class' => MenuItemTextType::class,
            'value' => null,
            'target' => '_self',
            'enabled' => true,
        ], $attributes);
    }

    private function sync(array $state)
    {
        (new MenuBuilderField('', 'menu_items'))->syncMenuItems($this->menu, ['en' => $state]);
    }

    private function tree($items = null)
    {
        return ($items ?? $this->menu->rootMenuItems()->where('locale', 'en')->get())
            ->map(fn ($item) => [$item->name, $this->tree($item->children)])
            ->all();
    }
}
