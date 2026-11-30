<?php

namespace Outl1ne\MenuBuilder\Http\Requests;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Outl1ne\MenuBuilder\MenuBuilder;
use Laravel\Nova\Http\Requests\NovaRequest;
use Illuminate\Foundation\Http\FormRequest;

class MenuItemFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return resolve(MenuBuilder::class)->authorize(request()) ? true : false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $menu = MenuBuilder::getMenuClass()::find($this->input('menu_id'));
        $menuItem = MenuBuilder::getMenuItemClass()::without('children')->find($this->input('item.id'));

        // The type is shared between locales
        $onlyThisLocale = $this->boolean('only_this_locale') && $this->input('item.class');
        $classes = $onlyThisLocale ? [$this->input('item.class')] : static::allowedClasses($menu, $menuItem);

        return array_merge(
            static::rulesFor($this->input('class'), $menuItem, $classes),
            [
                'locale' => ['required', Rule::in(static::allowedLocales($menuItem))],
                'locales' => 'required|array',
                'locales.*' => [Rule::in(static::allowedLocales($menuItem))],
            ]
        );
    }

    public function getValues()
    {
        return static::valuesFrom($this->all());
    }

    /**
     * Picks the values that may be set on a menu item from user input.
     */
    public static function valuesFrom(array $input): array
    {
        $keys = ['name', 'enabled', 'nestable', 'target', 'class', 'value'];
        foreach ($input as $key => $value) {
            if (Str::startsWith($key, 'data->')) $keys[] = $key;
        }
        return Arr::only($input, $keys);
    }

    /**
     * Returns the types that a menu's item can have.
     */
    public static function allowedClasses($menu, $menuItem = null): array
    {
        return array_filter([...MenuBuilder::getMenuItemTypesOf($menu), $menuItem?->class]);
    }

    /**
     * Returns the locales that an item can be in. Also includes the current ones, as they may have been removed from the config.
     */
    public static function allowedLocales($menuItem = null): array
    {
        return array_map('strval', [...array_keys(MenuBuilder::getLocales()), ...($menuItem?->locales ?? [])]);
    }

    /**
     * Returns the validation rules for a menu item of the given type.
     *
     * @param string|null $menuLinkableClass
     * @param $menuItem The existing menu item or null if it's being created.
     * @param array $allowedClasses
     */
    public static function rulesFor(?string $menuLinkableClass, $menuItem, array $allowedClasses): array
    {
        if (!in_array($menuLinkableClass, $allowedClasses, true) || !class_exists($menuLinkableClass)) {
            return [
                'name' => 'required',
                'class' => ['required', Rule::in($allowedClasses)],
            ];
        }

        $menusTableName = MenuBuilder::getMenusTableName();
        $menuItemRules = $menuLinkableClass::getRules();

        $fields = MenuBuilder::getFieldsFromMenuItemTypeClass($menuLinkableClass);
        $novaRequest = app()->make(NovaRequest::class);
        $fieldRules = collect($fields)
            ->map(fn ($field) => $field->{$menuItem ? 'getUpdateRules' : 'getCreationRules'}($novaRequest))
            ->mapWithKeys(fn ($v) => $v)
            ->toArray();

        $dataRules = [];
        foreach ($menuItemRules as $key => $rule) {
            if ($key !== 'value' && !Str::startsWith($key, 'data->')) $key = "data->{$key}";
            $dataRules[$key] = $rule;
        }

        foreach ($fieldRules as $key => $rule) {
            if ($menuItem) $rule = Str::replace('{resourceId}', $menuItem->id, $rule);
            $dataRules[$key] = $rule;
        }

        return array_merge([
            'menu_id' => "required|exists:$menusTableName,id",
            'name' => 'required|min:1',
            'value' => 'present',
            'class' => 'required',
            'target' => 'required|in:_self,_blank'
        ], $dataRules);
    }
}
