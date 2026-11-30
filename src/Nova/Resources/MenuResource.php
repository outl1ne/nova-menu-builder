<?php

namespace Versioon\MenuBuilder\Nova\Resources;

use Laravel\Nova\Panel;
use Laravel\Nova\Resource;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\FieldCollection;
use Laravel\Nova\Http\Requests\NovaRequest;
use Versioon\MenuBuilder\MenuBuilder;
use Versioon\MenuBuilder\Nova\Fields\MenuBuilderField;

class MenuResource extends Resource
{
    public static $model = \Versioon\MenuBuilder\Models\Menu::class;
    public static $search = ['name', 'slug'];
    public static $displayInNavigation = false;

    public function __construct($resource)
    {
        $this->resource = $resource;
        static::$model = MenuBuilder::getMenuClass();
    }

    public static function label()
    {
        return __('novaMenuBuilder.menuResourceLabel');
    }

    public static function singularLabel()
    {
        return __('novaMenuBuilder.menuResourceSingularLabel');
    }

    public static function uriKey()
    {
        return 'nova-menus';
    }

    public function title()
    {
        return $this->name . ' (' . $this->slug . ')';
    }

    public function fields(Request $request)
    {
        $menusTableName = MenuBuilder::getMenusTableName();
        $menuOptions = collect(MenuBuilder::getMenus())
            ->mapWithKeys(function ($menu, $key) {
                return [$key => $menu['name']];
            })
            ->toArray();

        $maxDepth = 10;
        if ($this->slug) $maxDepth = MenuBuilder::getMenuConfig($this->slug)['max_depth'] ?? 10;

        return [
            Text::make(__('novaMenuBuilder.nameFieldName'), 'name')
                ->sortable()
                ->rules('required', 'max:255'),

            Select::make(__('novaMenuBuilder.menuResourceSingularLabel'), 'slug')
                ->options($menuOptions)
                ->onlyOnForms()
                ->hideWhenUpdating()
                ->creationRules('required', 'max:255', "unique_menu:$menusTableName,slug,NULL,id"),

            Text::make(__('novaMenuBuilder.menuResourceSingularLabel'), 'slug', function ($key) {
                $menu = MenuBuilder::getMenus()[$key] ?? null;
                if (!$menu) return "<s>{$key}</s>";
                return "<span class='whitespace-no-wrap'><b>{$menu['name']}</b> <i>({$key})</i></span>";
            })
                ->hideWhenCreating()
                ->readonly() // Can't be changed, as the available menu item types depend on it
                ->asHtml(),

            Panel::make(__('novaMenuBuilder.menuItemsPanelName'), [
                MenuBuilderField::make('', 'menu_items')
                    ->hideWhenCreating()
                    ->maxDepth($maxDepth),
            ])
        ];
    }

    /**
     * Fields are displayed in a narrow column on the update view. This is set here and not on
     * the panel, because Nova also uses this method when refreshing dependent fields.
     */
    public function updateFields(NovaRequest $request): FieldCollection
    {
        $fields = parent::updateFields($request);

        // Displayed as text instead of a disabled input
        $fields->where('attribute', 'slug')->each(fn ($field) => $field->component = 'menu-builder-text-field');

        if ($this->hasMenuBuilder($fields)) {
            $fields->each(fn ($field) => $field->stacked()->fullWidth());
        }

        return $fields;
    }

    /**
     * Displays the default panel and the menu items side by side on the update view.
     */
    public function availablePanelsForUpdate(NovaRequest $request, ?Resource $resource = null, ?FieldCollection $fields = null): array
    {
        $panels = collect(parent::availablePanelsForUpdate($request, $resource, $fields));

        $isPanel = fn ($panel) => $panel->component === 'panel';
        $builderPanel = $panels->filter($isPanel)->first(fn ($panel) => $this->hasMenuBuilder($panel->meta['fields'] ?? []));
        if (!$builderPanel) return $panels->all();

        $name = (string) Panel::defaultNameForUpdate($resource ?? $request->newResource());

        [$merged, $others] = $panels->partition(
            fn ($panel) => $panel === $builderPanel || ($isPanel($panel) && (string) $panel->name === $name)
        );

        $editor = Panel::makeDefault($name, $merged->flatMap(fn ($panel) => $panel->meta['fields'])->values())
            ->withComponent('menu-editor-panel');

        return [$editor, ...$others->values()];
    }

    protected function hasMenuBuilder($fields): bool
    {
        return collect($fields)->contains(fn ($field) => $field instanceof MenuBuilderField);
    }

    public function authorizedToReplicate(Request $request)
    {
        return false;
    }
}
