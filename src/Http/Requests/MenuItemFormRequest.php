<?php

namespace Outl1ne\MenuBuilder\Http\Requests;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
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
        $menuItem = MenuBuilder::getMenuItemClass()::find($this->route('menuItem'));

        return static::rulesFor($this->input('class'), $menuItem);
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
        $keys = ['name', 'enabled', 'nestable', 'target', 'class', 'value', 'menu_id', 'locale'];
        foreach ($input as $key => $value) {
            if (Str::startsWith($key, 'data->')) $keys[] = $key;
        }
        return Arr::only($input, $keys);
    }

    /**
     * Sets validated values on a menu item, replacing all of its custom data.
     */
    public static function fillItem($menuItem, array $values)
    {
        $menuItem->data = [];
        foreach ($values as $key => $value) {
            $menuItem->{$key} = $value;
        }
        return $menuItem;
    }

    /**
     * Returns the validation rules for a menu item of the given type.
     *
     * @param string|null $menuLinkableClass
     * @param $menuItem The existing menu item or null if it's being created.
     */
    public static function rulesFor(?string $menuLinkableClass, $menuItem = null): array
    {
        if (!$menuLinkableClass) {
            return [
                'name' => 'required',
                'class' => 'required',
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
            'locale' => 'required',
            'value' => 'present',
            'class' => 'required',
            'target' => 'required|in:_self,_blank'
        ], $dataRules);
    }
}
