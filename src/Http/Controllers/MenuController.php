<?php

namespace Versioon\MenuBuilder\Http\Controllers;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Routing\Controller;
use Versioon\MenuBuilder\MenuBuilder;
use Versioon\MenuBuilder\Models\MenuItem;
use Versioon\MenuBuilder\Http\Requests\MenuItemFormRequest;

class MenuController extends Controller
{
    public function getMenus(Request $request)
    {
        $menuModel = MenuBuilder::getMenuClass();
        $query = $menuModel::query();

        if ($request->boolean('notEmpty')) $query->whereHas('rootMenuItems');

        return $query->get()->map(function ($menu) {
            return [
                'id' => $menu->id,
                'title' => "{$menu->name} ({$menu->slug})",
                'name' => $menu->name,
                'slug' => $menu->slug,
            ];
        });
    }

    /**
     * Returns the menu items of one menu in all locales.
     *
     * @param Illuminate\Http\Request $request
     * @param $menuId
     * @return Illuminate\Http\Response
     **/
    public function getMenuItems(Request $request, $menuId)
    {
        $menu = MenuBuilder::getMenuClass()::find($menuId);

        if (empty($menu)) return response()->json(['menu' => 'menu_not_found'], 400);

        $menuItems = $menu
            ->rootMenuItems()
            ->get()
            ->filter(fn ($item) => class_exists($item->class))
            ->map(fn ($item) => $this->formatTree($item))
            ->values();

        return response()->json($menuItems, 200);
    }

    /**
     * Returns the values and fields of a (staged) menu item in one locale, optionally with the shared content.
     *
     * @param Illuminate\Http\Request $request
     * @return Illuminate\Http\Response
     **/
    public function resolveMenuItem(Request $request)
    {
        $data = $request->validate(['item' => 'required|array', 'locale' => 'required|string']);

        $item = $this->makeItem($data['item']);
        if ($request->boolean('shared')) $item->translations = array_map(fn ($own) => Arr::except($own, MenuItem::CONTENT), $item->translations ?? []);
        $item = $item->forLocale($data['locale']);

        return response()->json([
            ...Arr::only($item->getAttributes(), ['name', 'class', 'value', 'target']),
            'data' => $item->data,
            'enabled' => (bool) $item->getAttributes()['enabled'],
            'fields' => $item->fields,
        ], 200);
    }

    /**
     * Validates a new or changed MenuItem and returns what it would look like, without saving it.
     *
     * @param Versioon\MenuBuilder\Http\Requests\MenuItemFormRequest $request
     * @return Illuminate\Http\Response
     */
    public function previewMenuItem(MenuItemFormRequest $request)
    {
        $locale = $request->input('locale');
        $item = $this->makeItem($request->input('item') ?? ['locales' => [$locale]]);

        // Converts the keys of custom fields (ie "data->panel->icon")
        $values = $request->getValues();
        $menuItemModel = MenuBuilder::getMenuItemClass();
        $input = new $menuItemModel(['data' => []]);
        foreach ($values as $key => $value) $input->{$key} = $value;

        $item->fillForLocale(
            Arr::only($values, ['name', 'enabled', 'nestable', 'target', 'class', 'value']) + ['data' => $input->data],
            $locale,
            $request->boolean('own_content')
        );
        $item->setLocales($request->input('locales'));

        return response()->json($this->formatItem($item), 200);
    }

    /**
     * Adds (staged) menu items to locales and returns them, without saving them.
     *
     * @param Illuminate\Http\Request $request
     * @return Illuminate\Http\Response
     */
    public function prefillMenuItems(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array',
            'items.*' => 'array',
            'locales' => 'required|array',
            'locales.*' => [Rule::in(MenuItemFormRequest::allowedLocales())],
            'from' => 'nullable|string',
        ]);

        return response()->json(array_map(function ($values) use ($data) {
            $item = $this->makeItem($values);
            foreach ($data['locales'] as $locale) $item->addLocale($locale, $data['from'] ?? null);

            return $this->formatItem($item);
        }, $data['items']), 200);
    }

    /**
     * Get link types for locale.
     *
     * @param string $locale
     * @return Illuminate\Http\Response
     **/
    public function getMenuItemTypes(Request $request, $menuId)
    {
        $menu = MenuBuilder::getMenuClass()::find($menuId);
        if ($menu === null) return response()->json(['error' => 'menu_not_found'], 404);
        $locale = $request->input('locale');
        if ($locale === null) return response()->json(['error' => 'locale_required'], 400);

        $menuItemTypes = [];

        foreach (MenuBuilder::getMenuItemTypesOf($menu) as $typeClass) {
            if (!class_exists($typeClass)) continue;

            $data = [
                'name' => $typeClass::getName(),
                'type' => $typeClass::getType(),
                'fields' => MenuBuilder::getFieldsFromMenuItemTypeClass($typeClass) ?? [],
                'class' => $typeClass
            ];

            if (method_exists($typeClass, 'getOptions')) {
                $options = $typeClass::getOptions($locale) ?? [];
                $data['options'] = array_map(function ($value, $key) {
                    return ['id' => (string) $key, 'label' => $value];
                }, array_values($options), array_keys($options));
            }

            $menuItemTypes[] = $data;
        }

        return response()->json($menuItemTypes, 200);
    }


    // ------------------------------
    // Helpers
    // ------------------------------

    /**
     * Makes a menu item from its staged attributes, see formatItem().
     */
    protected function makeItem(array $values)
    {
        $menuItemModel = MenuBuilder::getMenuItemClass();

        $item = isset($values['id']) ? $menuItemModel::without('children')->find($values['id']) : null;
        $item ??= (new $menuItemModel)->forceFill(['enabled' => true, 'nestable' => true]); // Database defaults

        return $item
            ->forceFill(Arr::only($values, MenuItem::STAGED))
            ->setRelation('children', $item->newCollection());
    }

    protected function formatTree($item): array
    {
        return $this->formatItem($item) + [
            'children' => $item->children->map(fn ($child) => $this->formatTree($child))->all(),
        ];
    }

    /**
     * Returns the attributes that can be staged and how the item is displayed in each of its locales.
     */
    protected function formatItem($item): array
    {
        $display = [];
        foreach ($item->locales ?? [] as $locale) {
            $localized = $item->withValuesOf($locale);

            $display[$locale] = [
                'name' => $localized->name,
                'displayValue' => $localized->displayValue,
                'enabled' => (bool) $localized->enabled,
            ];
        }

        return [
            'id' => $item->id,
            ...Arr::only($item->getAttributes(), ['name', 'class', 'value', 'target']),
            'enabled' => (bool) $item->getAttributes()['enabled'],
            'nestable' => (bool) $item->nestable,
            'data' => $item->data ?? [],
            'locales' => $item->locales ?? [],
            'translations' => $item->translations ?? [],
            'display' => $display,
        ];
    }
}
