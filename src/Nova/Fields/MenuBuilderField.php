<?php

namespace Outl1ne\MenuBuilder\Nova\Fields;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Nova\Fields\Field;
use Illuminate\Validation\Rule;
use Outl1ne\MenuBuilder\MenuBuilder;
use Outl1ne\MenuBuilder\Models\MenuItem;
use Illuminate\Support\Facades\Validator;
use Laravel\Nova\Http\Requests\NovaRequest;
use Illuminate\Validation\ValidationException;
use Outl1ne\MenuBuilder\Http\Requests\MenuItemFormRequest;

class MenuBuilderField extends Field
{
    public $component = 'menu-builder-field';

    public function __construct($name, $attribute = null, ?callable $resolveCallback = null)
    {
        parent::__construct($name, $attribute, $resolveCallback);

        $menuModel = MenuBuilder::getMenuClass();

        $this->withMeta([
            'locales' => MenuBuilder::getLocales(),
            'maxDepth' => 10,
            'menuCount' => $menuModel::count(),
            'showDuplicate' => MenuBuilder::showDuplicate(),
            'collapsedAsDefault' => MenuBuilder::collapsedAsDefault(),
        ]);
    }

    public function maxDepth($maxDepth = 10)
    {
        return $this->withMeta(['maxDepth' => $maxDepth]);
    }

    /**
     * Nova doesn't fill readonly fields, but custom resources based on older versions
     * of this package still call ->readonly(), which would discard the staged changes.
     */
    public function isReadonly(NovaRequest $request): bool
    {
        return false;
    }

    /**
     * Returns a callback that Nova runs inside its update transaction, after the menu has been saved.
     */
    protected function fillAttributeFromRequest(NovaRequest $request, string $requestAttribute, object $model, string $attribute)
    {
        $value = $request->input($requestAttribute);
        if (blank($value)) return null;

        $staged = is_string($value) ? json_decode($value, true) : null;

        // Also the case when it's sent by an outdated version of the menu builder
        if (!is_array($staged['items'] ?? null)) $this->failWith(__('novaMenuBuilder.menuChanged'));

        return fn () => $this->syncMenuItems($model, $staged);
    }

    /**
     * Saves the changes staged in the menu builder.
     *
     * @param $menu
     * @param array $staged ['items' => [[id, source_id, changes, children], ...], 'deleted' => [id, ...]]
     */
    public function syncMenuItems($menu, array $staged): void
    {
        $menuItemClass = MenuBuilder::getMenuItemClass();

        // Load the originals of copied items before writing anything, so that the copies are
        // unaffected by the same save also changing or deleting the originals.
        $sourceIds = [];
        array_walk_recursive($staged, function ($value, $key) use (&$sourceIds) {
            if ($key === 'source_id') $sourceIds[] = (int) $value;
        });
        $sources = $menuItemClass::without('children')->whereIn('id', $sourceIds)->get()->keyBy('id');

        // Only items of this menu can be changed
        $existing = $menuItemClass::without('children')->where('menu_id', $menu->id)->get()->keyBy('id');

        $this->saveTree($staged['items'], $existing, $sources, $menu);

        // Must come after saving the tree, which moves away the children that were dragged out of a deleted item
        foreach ($staged['deleted'] ?? [] as $id) {
            if ($menuItem = $existing->pull($id)) $this->deleteTree($menuItem, $existing);
        }

        // Lets Nova detect that the menu has been changed in the meantime
        $menu->touch();
    }

    protected function saveTree(array $nodes, $existing, $sources, $menu, $parent = null): void
    {
        $menuItemClass = MenuBuilder::getMenuItemClass();

        foreach (array_values($nodes) as $i => $node) {
            $changes = $node['changes'] ?? null;
            $isNew = !isset($node['id']);

            // Pulled, as an item can't be in the tree twice
            if (!$isNew) $menuItem = $existing->pull($node['id']);
            elseif (isset($node['source_id'])) $menuItem = $this->copyItem($sources->get($node['source_id']), $menu);
            else $menuItem = $changes ? new $menuItemClass : null;

            if (!$menuItem) $this->failWith(__('novaMenuBuilder.menuChanged'));

            if ($changes) $this->fillItem($menuItem, $changes, $menu, $isNew);

            // Sub-items would otherwise be in a locale without their parent
            if ($parent && array_diff($menuItem->locales ?? [], $parent->locales ?? [])) {
                $this->failWith(__('novaMenuBuilder.menuChanged'));
            }

            // Save one by one to trigger observer(s)
            $menuItem->menu_id = $menu->id;
            $menuItem->parent_id = $parent?->id;
            $menuItem->order = $i + 1;
            $menuItem->save();

            $this->saveTree($node['children'] ?? [], $existing, $sources, $menu, $menuItem);
        }
    }

    /**
     * Validates the staged attributes in all locales and sets them on the item.
     */
    protected function fillItem($menuItem, array $changes, $menu, bool $isNew): void
    {
        $original = $isNew ? null : clone $menuItem;
        $locales = MenuItemFormRequest::allowedLocales($original);
        $changes = Arr::only($changes, MenuItem::STAGED);

        $validator = Validator::make($changes, [
            'name' => 'required|string',
            'data' => 'nullable|array',
            'locales' => 'required|array',
            'locales.*' => ['distinct', Rule::in($locales)],
            'translations' => 'nullable|array',
            'translations.*' => 'array',
            'translations.*.data' => 'nullable|array',
        ]);
        $this->failIfInvalid($validator, is_string($changes['name'] ?? null) ? $changes['name'] : '');

        $translations = Arr::only($changes['translations'] ?? [], [...$locales, ...array_keys($menuItem->translations ?? [])]);
        $changes['translations'] = array_map(fn ($own) => Arr::only($own, MenuItem::TRANSLATABLE), $translations);

        $menuItem->forceFill($changes);

        $classes = MenuItemFormRequest::allowedClasses($menu, $original);
        $rules = MenuItemFormRequest::rulesFor($menuItem->class, $original, $classes);

        foreach ($menuItem->locales as $locale) {
            $localized = $menuItem->withValuesOf($locale);
            $values = Arr::only($localized->getAttributes(), ['name', 'class', 'value', 'target']) + ['menu_id' => $menu->id];

            foreach ($rules as $key => $rule) {
                if (!Str::startsWith($key, 'data->')) continue;

                $path = explode('->', Str::after($key, 'data->'));
                if (Arr::has($localized->data ?? [], implode('.', $path))) $values[$key] = data_get($localized->data, $path);
            }

            $this->failIfInvalid(Validator::make($values, $rules), "{$localized->name} ({$locale})");
        }
    }

    protected function copyItem($source, $menu)
    {
        if (!$source) return null;

        // Columns that an app has added (ie the ID of a related item) don't necessarily apply to a duplicate
        return $source->replicate($source->menu_id == $menu->id ? array_filter(
            array_keys($source->getAttributes()),
            fn ($key) => !$source->isFillable($key) && !in_array($key, MenuItem::STAGED)
        ) : null);
    }

    protected function deleteTree($menuItem, $existing): void
    {
        foreach ($existing->where('parent_id', $menuItem->id) as $child) {
            $this->deleteTree($child, $existing);
        }

        $menuItem->delete();
    }

    protected function failIfInvalid($validator, string $name): void
    {
        if ($validator->fails()) $this->failWith("{$name}: {$validator->errors()->first()}");
    }

    protected function failWith(string $message): void
    {
        throw ValidationException::withMessages([$this->attribute => $message]);
    }
}
