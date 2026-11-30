<?php

namespace Outl1ne\MenuBuilder\Nova\Fields;

use Laravel\Nova\Fields\Field;
use Outl1ne\MenuBuilder\MenuBuilder;
use Illuminate\Support\Facades\Validator;
use Laravel\Nova\Http\Requests\NovaRequest;
use Illuminate\Validation\ValidationException;
use Outl1ne\MenuBuilder\Http\Requests\MenuItemFormRequest;

class MenuBuilderField extends Field
{
    public $component = 'menu-builder-field';

    public function __construct($name, $attribute = null, callable $resolveCallback = null)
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
        if (!is_array($staged)) $this->failWith(__('novaMenuBuilder.serverError'));

        return fn () => $this->syncMenuItems($model, $staged);
    }

    /**
     * Saves the changes staged in the menu builder.
     *
     * @param $menu
     * @param array $staged [locale => ['items' => [[id, source_id, changes, children], ...], 'deleted' => [id, ...]]]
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

        foreach ($staged as $locale => $state) {
            // Only items of this menu and locale can be changed
            $existing = $menuItemClass::without('children')
                ->where('menu_id', $menu->id)
                ->where('locale', $locale)
                ->get()
                ->keyBy('id');

            $this->saveTree($state['items'] ?? [], $existing, $sources, ['menu_id' => $menu->id, 'locale' => $locale]);

            // Must come after saving the tree, which moves away the children that were dragged out of a deleted item
            foreach ($state['deleted'] ?? [] as $id) {
                if ($menuItem = $existing->get($id)) $this->deleteTree($menuItem, $existing);
            }
        }
    }

    protected function saveTree(array $nodes, $existing, $sources, array $scope, $parentId = null): void
    {
        $menuItemClass = MenuBuilder::getMenuItemClass();

        foreach (array_values($nodes) as $i => $node) {
            $changes = $node['changes'] ?? null;

            if (isset($node['id'])) $menuItem = $existing->get($node['id']);
            elseif (isset($node['source_id'])) $menuItem = $this->copyItem($sources->get($node['source_id']), $scope);
            else $menuItem = $changes ? new $menuItemClass : null;

            if (!$menuItem) $this->failWith(__('novaMenuBuilder.menuChanged'));

            if ($changes) {
                $changes = array_merge($changes, $scope);
                $rules = MenuItemFormRequest::rulesFor($changes['class'] ?? null, $menuItem->exists ? $menuItem : null);
                $validator = Validator::make($changes, $rules);

                if ($validator->fails()) {
                    $this->failWith(($changes['name'] ?? '') . ': ' . $validator->errors()->first());
                }

                MenuItemFormRequest::fillItem($menuItem, MenuItemFormRequest::valuesFrom($changes));
            }

            // Save one by one to trigger observer(s)
            $menuItem->menu_id = $scope['menu_id'];
            $menuItem->locale = $scope['locale'];
            $menuItem->parent_id = $parentId;
            $menuItem->order = $i + 1;
            $menuItem->save();

            $this->saveTree($node['children'] ?? [], $existing, $sources, $scope, $menuItem->id);
        }
    }

    protected function copyItem($source, array $scope)
    {
        if (!$source) return null;

        $isDuplicate = $source->menu_id == $scope['menu_id'] && $source->locale == $scope['locale'];

        // Columns that an app has added (ie the ID of a related item) don't necessarily apply to a duplicate
        return $source->replicate($isDuplicate ? array_filter(
            array_keys($source->getAttributes()),
            fn ($key) => !$source->isFillable($key) && $key !== 'nestable'
        ) : null);
    }

    protected function deleteTree($menuItem, $existing): void
    {
        foreach ($existing->where('parent_id', $menuItem->id) as $child) {
            $this->deleteTree($child, $existing);
        }

        $menuItem->delete();
    }

    protected function failWith(string $message): void
    {
        throw ValidationException::withMessages([$this->attribute => $message]);
    }
}
