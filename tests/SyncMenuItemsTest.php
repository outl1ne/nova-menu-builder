<?php

namespace Versioon\MenuBuilder\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Versioon\MenuBuilder\Models\Menu;
use Illuminate\Support\Facades\Schema;
use Versioon\MenuBuilder\Models\MenuItem;
use Laravel\Nova\Http\Requests\NovaRequest;
use Illuminate\Validation\ValidationException;
use Versioon\MenuBuilder\Nova\Fields\MenuBuilderField;
use Versioon\MenuBuilder\Nova\Resources\MenuResource;
use Versioon\MenuBuilder\MenuItemTypes\MenuItemTextType;
use Versioon\MenuBuilder\MenuItemTypes\MenuItemStaticURLType;

class SyncMenuItemsTest extends TestCase
{
    private $menu;

    public function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('nova-menu.locales', ['en' => 'English', 'de' => 'German', 'fr' => 'French']);
        $this->app['config']->set('nova-menu.menu_item_types', [
            MenuItemTextType::class, MenuItemStaticURLType::class, LocalizedType::class,
        ]);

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
            // Moved out of a deleted parent and to the front
            ['id' => $sale->id, 'children' => [
                ['id' => null, 'changes' => $this->changes('New', ['data' => ['icon' => 'star']]), 'children' => []],
            ]],
            // Changed after being duplicated
            ['id' => $home->id, 'changes' => $this->changes('Start'), 'children' => []],
            ['id' => null, 'source_id' => $home->id, 'children' => []],
            // Duplicate of an item that gets deleted
            ['id' => null, 'source_id' => $shoes->id, 'children' => []],
        ], [$shop->id, $shoes->id, $sneakers->id]);

        $this->assertSame([
            ['Sale', [['New', []]]],
            ['Start', []],
            ['Home', []],
            ['Shoes', []],
            ['Hidden', []],
        ], $this->tree('en'));

        $this->assertNull(MenuItem::find($sneakers->id));
        $this->assertNotNull(MenuItem::find($hidden->id));
        $this->assertSame(['icon' => 'star'], MenuItem::firstWhere('name', 'New')->data);
        $this->assertSame([], $home->fresh()->data);

        $copy = MenuItem::firstWhere('name', 'Home');
        $this->assertNotSame($home->id, $copy->id);
        $this->assertFalse($copy->enabled);
        $this->assertSame(['icon' => 'house'], $copy->data);
    }

    public function test_items_are_moved_in_all_locales()
    {
        $a = $this->createItem('A', ['locales' => ['en', 'de'], 'order' => 1]);
        $b = $this->createItem('B', ['locales' => ['de'], 'order' => 2]);
        $c = $this->createItem('C', ['locales' => ['en', 'de'], 'order' => 3]);

        $this->assertSame([['A', []], ['C', []]], $this->tree('en'));

        $this->sync([
            ['id' => $c->id, 'children' => [['id' => $b->id, 'children' => []]]],
            ['id' => $a->id, 'children' => []],
        ]);

        $this->assertSame([['C', []], ['A', []]], $this->tree('en'));
        $this->assertSame([['C', [['B', []]]], ['A', []]], $this->tree('de'));
        $this->assertSame([], $this->tree('fr'));
    }

    public function test_sub_items_keep_locales_that_their_parent_is_not_in()
    {
        $parent = $this->createItem('Parent', ['locales' => ['en']]);
        $child = $this->createItem('Child', ['locales' => ['en', 'de']]);
        $tree = fn ($changes = null) => [
            ['id' => $parent->id, 'changes' => $changes, 'children' => [['id' => $child->id, 'children' => []]]],
        ];

        $this->sync($tree());
        $this->assertSame([$parent->id, ['en', 'de']], [$child->fresh()->parent_id, $child->fresh()->locales]);
        $this->assertSame([['Parent', [['Child', []]]]], $this->tree('en'));
        $this->assertSame([], $this->tree('de'));

        // Displayed, once the parent is added
        $this->sync($tree($this->changes('Parent', ['locales' => ['en', 'de']])));
        $this->assertSame([['Parent', [['Child', []]]]], $this->tree('de'));
    }

    public function test_duplicates_only_keep_package_columns_but_copies_from_other_menus_keep_everything()
    {
        Schema::table((new MenuItem)->getTable(), fn ($table) => $table->integer('related_id')->nullable());

        $item = $this->createItem('Home', [
            'value' => 'x',
            'data' => ['icon' => 'house'],
            'locales' => ['en', 'de'],
            'translations' => ['de' => ['name' => 'Start']],
        ]);
        $item->forceFill(['related_id' => 7, 'nestable' => false])->save();
        $copy = ['id' => null, 'source_id' => $item->id, 'children' => []];
        $other = Menu::create(['name' => 'Other', 'slug' => 'other']);

        $this->sync([['id' => $item->id, 'children' => []], $copy]);
        (new MenuBuilderField('', 'menu_items'))->syncMenuItems($other, ['items' => [$copy], 'deleted' => []]);

        $duplicate = MenuItem::where('menu_id', $this->menu->id)->where('id', '!=', $item->id)->first();
        $this->assertNull($duplicate->related_id);
        $this->assertEquals(0, $duplicate->nestable);
        $this->assertSame(['x', ['icon' => 'house']], [$duplicate->value, $duplicate->data]);
        $this->assertSame([['Start', []], ['Start', []]], $this->tree('de'));

        $this->assertEquals(7, MenuItem::firstWhere('menu_id', $other->id)->related_id);
        $this->assertEquals(7, $item->fresh()->related_id);
    }

    public function test_it_rejects_items_of_another_menu()
    {
        $other = Menu::create(['name' => 'Other', 'slug' => 'other']);
        $foreign = $this->createItem('Foreign', ['menu_id' => $other->id]);

        // Deleting is a no-op
        $this->sync([], [$foreign->id]);
        $this->assertNotNull($foreign->fresh());

        $this->assertSyncFails([['id' => $foreign->id, 'children' => []]]);
    }

    public function test_it_rejects_missing_sources_and_repeated_items()
    {
        $item = $this->createItem('Home');

        $this->assertSyncFails([['id' => null, 'source_id' => 999, 'children' => []]]);
        $this->assertSyncFails([
            ['id' => $item->id, 'children' => []],
            ['id' => $item->id, 'children' => []],
        ]);
    }

    public function test_it_rejects_the_payload_of_older_versions()
    {
        $request = NovaRequest::create('/', 'PUT', ['menu_items' => json_encode(['en' => ['items' => [], 'deleted' => []]])]);

        $this->expectException(ValidationException::class);
        (new MenuBuilderField('', 'menu_items'))->fill($request, $this->menu);
    }

    public function test_saving_touches_the_menu()
    {
        $this->menu->forceFill(['updated_at' => now()->subDay()])->save();
        $this->sync([]);
        $this->assertTrue($this->menu->fresh()->updated_at->isToday());
    }

    public function test_it_validates_changes_and_ignores_protected_attributes()
    {
        $item = $this->createItem('Home');
        $other = Menu::create(['name' => 'Other', 'slug' => 'other']);
        $fails = fn ($changes) => $this->assertSyncFails([['id' => $item->id, 'changes' => $changes, 'children' => []]]);

        $this->sync([['id' => $item->id, 'changes' => $this->changes('Home', [
            'id' => 999, 'parent_id' => 999, 'order' => 999, 'menu_id' => $other->id,
            'locales' => ['en', 'de'],
            'translations' => ['de' => ['name' => 'Start', 'parent_id' => 999], 'xx' => ['name' => 'X']],
        ]), 'children' => []]]);

        $this->assertSame([['Home', []]], $this->tree('en'));
        $this->assertSame(['de' => ['name' => 'Start']], $item->fresh()->translations);

        $fails($this->changes('Home', ['locales' => []]));
        $fails($this->changes('Home', ['locales' => ['xx']]));
        $fails($this->changes('Home', ['locales' => ['en', 'en']]));
        $fails($this->changes('Home', ['class' => self::class]));

        // Values of each locale are validated
        $url = ['class' => MenuItemStaticURLType::class, 'value' => '/', 'locales' => ['en', 'de']];
        $message = $fails($this->changes('Link', $url + ['translations' => ['de' => ['name' => 'Verweis', 'value' => '']]]));
        $this->assertStringStartsWith('Verweis (de): ', $message);

        $this->sync([['id' => $item->id, 'changes' => $this->changes('Link', $url), 'children' => []]]);
        $this->assertSame('/', $item->fresh()->value);
    }

    public function test_content_is_shared_unless_a_locale_has_its_own()
    {
        $item = $this->createItem('Home', ['value' => '/', 'data' => ['q' => 'a', 'icon' => 'x'], 'locales' => ['en', 'de', 'fr']]);
        $values = fn ($changes = []) => $changes + [
            'name' => 'Home', 'enabled' => true, 'target' => '_self', 'value' => '/', 'class' => MenuItemTextType::class, 'data' => ['q' => 'a', 'icon' => 'x'],
        ];

        // Nothing changed
        $this->assertSame([], $item->fillForLocale($values(), 'de')->translations);

        // Separated, even though it's still the same
        $item->fillForLocale($values(), 'de', true);
        $this->assertSame([false, true, false], array_map(fn ($locale) => $item->hasOwnContent($locale), ['en', 'de', 'fr']));
        $this->assertSame(['/', '_self', ['q' => 'a', 'icon' => 'x']], $this->valuesIn($item, 'de'));

        // Changes of the others no longer apply to it, including new and removed custom fields
        $item->fillForLocale($values(['value' => '/home', 'target' => '_blank', 'data' => ['q' => 'c', 'new' => 'y']]), 'en');
        $this->assertSame(['/home', '_blank', ['q' => 'c', 'new' => 'y']], $this->valuesIn($item, 'fr'));
        $this->assertSame(['/', '_blank', ['q' => 'a', 'icon' => 'x']], $this->valuesIn($item, 'de'));

        // Nor the other way around
        $item->fillForLocale($values(['value' => '/de', 'target' => '_blank', 'data' => ['q' => null, 'icon' => 'x']]), 'de', true);
        $this->assertSame(['/de', '_blank', ['q' => null, 'icon' => 'x']], $this->valuesIn($item, 'de'));
        $this->assertSame(['/home', '_blank', ['q' => 'c', 'new' => 'y']], $this->valuesIn($item, 'en'));

        // Not even if it's the same again
        $same = $values(['value' => '/home', 'target' => '_blank', 'data' => ['q' => 'c', 'new' => 'y']]);
        $this->assertTrue($item->fillForLocale($same, 'de', true)->hasOwnContent('de'));

        // Until it's no longer separate
        $this->assertSame([], $item->fillForLocale($same, 'de')->translations);

        // Empty and missing values aren't changes
        $item->data = ['q' => ''];
        $this->assertSame(['q' => ''], $item->fillForLocale(['data' => ['q' => null, 'icon' => null]], 'en')->data);
        $item->data = ['q' => 'c', 'new' => 'y'];

        // If it doesn't include the value, only some of the data differs
        $item->translations = ['de' => ['data' => ['q' => 'b']]];
        $this->assertSame(['q' => 'b', 'new' => 'y'], $item->forLocale('de')->data);
        $item->fillForLocale($values(['value' => '/home', 'data' => ['q' => 'b', 'new' => 'y']]), 'de', true);
        $this->assertSame(['de' => ['data' => ['q' => 'b', 'new' => 'y'], 'value' => '/home']], $item->translations);
        $item->translations = [];

        // Names are always kept per locale, targets and states are always shared
        $item->fillForLocale(['name' => 'Start', 'enabled' => false, 'target' => '_self'], 'de');
        $this->assertSame(['de' => ['name' => 'Start']], $item->translations);
        $this->assertSame(['Home', false], [$item->forLocale('en')->name, $item->forLocale('en')->enabled]);
        $this->assertSame(['Start', false], [$item->forLocale('de')->name, $item->forLocale('de')->enabled]);
        $this->assertSame(['_self', '_self'], [$item->forLocale('en')->target, $item->forLocale('de')->target]);

        // Ignored, even if they were stored before
        $item->forceFill(['enabled' => true, 'translations' => ['de' => ['enabled' => false, 'target' => '_blank']]]);
        $this->assertSame([true, '_self'], [$item->forLocale('de')->enabled, $item->forLocale('de')->target]);
        $item->translations = [];

        // Custom fields can have the same names as attributes
        $item->fillForLocale(['data' => ['name' => 'x', 'enabled' => '1']], 'en');
        $this->assertSame(['name' => 'x', 'enabled' => '1'], $item->forLocale('fr')->data);
    }

    public function test_the_only_locale_sets_the_shared_values_unless_it_has_separate_ones()
    {
        $item = $this->createItem('Home', ['locales' => ['de']]);
        $item->fillForLocale(['name' => 'Anfang', 'enabled' => false, 'data' => ['a' => 1]], 'de', true);

        $this->assertSame(['Anfang', false, ['a' => 1], []], [$item->name, $item->enabled, $item->data, $item->translations]);

        // English was removed and keeps the shared values
        $item = $this->createItem('Home', ['locales' => ['de'], 'value' => '/en', 'translations' => ['de' => ['name' => 'Start', 'value' => '/de']]]);
        $item->fillForLocale(['name' => 'Anfang', 'value' => '/de'], 'de', true);

        $this->assertSame(['Home', '/en', ['de' => ['name' => 'Anfang', 'value' => '/de']]], [$item->name, $item->value, $item->translations]);
    }

    public function test_changing_the_type_resets_the_values_of_all_locales()
    {
        $item = $this->createItem('Home', [
            'locales' => ['en', 'de'],
            'data' => ['q' => 'a'],
            'translations' => ['de' => ['name' => 'Start', 'value' => '/de', 'data' => ['q' => 'b']]],
        ]);
        $item->fillForLocale(['class' => MenuItemStaticURLType::class, 'value' => '/', 'data' => []], 'en');

        $this->assertSame(['de' => ['name' => 'Start']], $item->translations);
        $this->assertSame(['/', '_self', []], $this->valuesIn($item, 'de'));
    }

    public function test_removed_locales_keep_their_values()
    {
        $item = $this->createItem('Home', ['locales' => ['en', 'de'], 'translations' => ['de' => ['name' => 'Start']]]);

        $item->setLocales(['en']);
        $this->assertSame(['en'], $item->locales);

        $item->setLocales(['en', 'de', 'fr']);
        $this->assertSame(['en', 'de', 'fr'], $item->locales);
        $this->assertSame('Start', $item->forLocale('de')->name);
        $this->assertSame('Home', $item->forLocale('fr')->name);
    }

    public function test_types_can_localize_items()
    {
        $item = $this->createItem('Home', [
            'class' => LocalizedType::class,
            'locales' => ['en', 'de'],
            'data' => ['q' => 'a'],
            'translations' => ['de' => ['name' => 'Start', 'data' => ['q' => 'b']]],
        ]);

        $item->addLocale('fr', 'de');

        // Its state is shared, so it can't be changed
        $this->assertSame(['fr: Start', true, ['q' => 'b']], [
            $item->forLocale('fr')->name, $item->forLocale('fr')->enabled, $item->forLocale('fr')->data,
        ]);
        $this->assertSame(['Home', true, 'Start'], [
            $item->forLocale('en')->name, $item->forLocale('en')->enabled, $item->forLocale('de')->name,
        ]);

        // Not when they're restored
        $item->setLocales(['en'])->addLocale('de', 'fr');
        $this->assertSame('Start', $item->forLocale('de')->name);

        // The content is only separate if it was changed
        $item = $this->createItem('Home', ['class' => LocalizedType::class, 'data' => ['q' => 'a']])->addLocale('fr');
        $this->assertSame(['fr' => ['name' => 'fr: Home']], $item->translations);

        $item = $this->createItem('Home', ['class' => LocalizedType::class, 'value' => '/'])->addLocale('fr');
        $this->assertSame([true, '/fr', '/'], [$item->hasOwnContent('fr'), $item->forLocale('fr')->value, $item->value]);
    }

    public function test_endpoints_do_not_save()
    {
        $item = $this->createItem('Home', ['locales' => ['en', 'de'], 'data' => ['q' => 'a']]);
        $this->createItem('Sub', ['parent_id' => $item->id, 'locales' => ['de']]);
        $this->authorizeNova();

        $tree = $this->getJson("/nova-vendor/nova-menu/menu/{$this->menu->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.display.de.name', 'Home')
            ->assertJsonPath('0.children.0.locales', ['de'])
            ->assertJsonMissingPath('0.fields')
            ->json();

        $payload = [
            'item' => $tree[0], 'menu_id' => $this->menu->id, 'locale' => 'de', 'locales' => ['en', 'de', 'fr'], 'own_content' => true,
            'name' => 'Start', 'class' => MenuItemTextType::class, 'value' => null, 'target' => '_self', 'enabled' => true, 'nestable' => true, 'data->q' => 'b',
        ];

        $preview = $this->postJson('/nova-vendor/nova-menu/items/preview', $payload)
            ->assertOk()
            ->assertJsonPath('id', $item->id)
            ->assertJsonPath('name', 'Home')
            ->assertJsonPath('translations', ['de' => ['name' => 'Start', 'value' => null, 'data' => ['q' => 'b']]])
            ->assertJsonPath('display.de.name', 'Start')
            ->json();

        $this->postJson('/nova-vendor/nova-menu/items/resolve', ['item' => $preview, 'locale' => 'de'])
            ->assertOk()
            ->assertJsonPath('name', 'Start')
            ->assertJsonPath('data.q', 'b')
            ->assertJsonPath('fields', []);

        // With the shared content
        $this->postJson('/nova-vendor/nova-menu/items/resolve', ['item' => $preview, 'locale' => 'de', 'shared' => true])
            ->assertOk()
            ->assertJsonPath('name', 'Start')
            ->assertJsonPath('data.q', 'a');

        $this->postJson('/nova-vendor/nova-menu/items/prefill', ['items' => [$tree[0]['children'][0]], 'locales' => ['fr'], 'from' => 'de'])
            ->assertOk()
            ->assertJsonPath('0.locales', ['de', 'fr'])
            ->assertJsonPath('0.display.fr.name', 'Sub');

        // A new item
        $this->postJson('/nova-vendor/nova-menu/items/preview', ['item' => null, 'own_content' => false] + $payload)
            ->assertOk()
            ->assertJsonPath('id', null)
            ->assertJsonPath('name', 'Start')
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('nestable', true)
            ->assertJsonPath('locales', ['de', 'en', 'fr'])
            ->assertJsonPath('translations', []);

        $fails = fn ($changes, $key) => $this->postJson('/nova-vendor/nova-menu/items/preview', $changes + $payload)->assertJsonValidationErrors($key);
        $fails(['name' => ''], 'name');
        $fails(['class' => ''], 'class');
        $fails(['class' => self::class], 'class');
        $fails(['class' => MenuItemStaticURLType::class, 'value' => '/'], 'class'); // Can't be changed in only one locale
        $fails(['locales' => []], 'locales');
        $fails(['locales' => ['xx']], 'locales.0');

        $this->assertSame([['Home', [['Sub', []]]]], $this->tree('de'));
        $this->assertSame([], $this->tree('fr'));
    }

    public function test_the_type_of_a_menu_can_only_be_chosen_when_creating_it()
    {
        $this->app['config']->set('nova-menu.menus', ['main' => ['name' => 'Main menu'], 'footer' => ['name' => 'Footer menu']]);
        $request = NovaRequest::create('/', 'PUT', ['name' => 'Renamed', 'slug' => 'footer', 'editing' => true, 'editMode' => 'update']);
        $this->app->instance('request', $request);
        $resource = new MenuResource($this->menu);

        $create = $resource->creationFields($request)->where('attribute', 'slug')->values();
        $this->assertSame(['select-field'], $create->pluck('component')->all());

        $update = $resource->updateFields($request)->where('attribute', 'slug')->values();
        $this->assertSame(['menu-builder-text-field'], $update->pluck('component')->all());

        [$menu] = MenuResource::fillForUpdate($request, $this->menu);
        $this->assertSame(['Renamed', 'main'], [$menu->name, $menu->slug]);
    }

    public function test_migration_keeps_items_in_their_locale()
    {
        $migration = require __DIR__ . '/../database/migrations/2026_12_01_000000_add_locales_to_menu_items_table.php';
        $en = $this->createItem('Home', ['locales' => ['en', 'de']]);
        $de = $this->createItem('Start', ['locales' => ['de']]);

        $migration->down();
        $this->assertFalse(Schema::hasColumn($en->getTable(), 'locales'));

        $migration->up();
        $this->assertFalse(Schema::hasColumn($en->getTable(), 'locale'));
        $this->assertSame([['en'], ['de']], [$en->fresh()->locales, $de->fresh()->locales]);
    }

    private function createItem(string $name, array $attributes = [])
    {
        return MenuItem::create(array_merge([
            'menu_id' => $this->menu->id,
            'locales' => ['en'],
            'translations' => [],
            'name' => $name,
            'class' => MenuItemTextType::class,
            'target' => '_self',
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
            'nestable' => true,
            'data' => [],
            'locales' => ['en'],
            'translations' => [],
        ], $attributes);
    }

    private function sync(array $items, array $deleted = [])
    {
        (new MenuBuilderField('', 'menu_items'))->syncMenuItems($this->menu, compact('items', 'deleted'));
    }

    private function assertSyncFails(array $items): string
    {
        DB::beginTransaction();

        try {
            $this->sync($items);
        } catch (ValidationException $e) {
            $this->addToAssertionCount(1);
            return $e->errors()['menu_items'][0];
        } finally {
            DB::rollBack();
        }

        $this->fail('Expected a validation error');
    }

    private function authorizeNova()
    {
        $this->withoutMiddleware();
        Gate::define('viewNova', fn ($user = null) => true);
    }

    private function valuesIn($item, string $locale)
    {
        $item = $item->forLocale($locale);

        return [$item->value, $item->target, $item->data];
    }

    private function tree(string $locale)
    {
        $format = function ($items) use (&$format) {
            return collect($items)->map(fn ($item) => [$item['name'], $format($item['children'])])->all();
        };

        return $format($this->menu->fresh()->formatForAPI($locale)['menuItems']);
    }
}

class LocalizedType extends MenuItemTextType
{
    public static function localizeItem($item, string $locale): void
    {
        $item->name = "{$locale}: {$item->name}";
        if ($item->value) $item->value .= $locale;
        $item->enabled = false;
    }
}
