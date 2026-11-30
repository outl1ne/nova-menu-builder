<?php

namespace Outl1ne\MenuBuilder\Models;

use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Model;
use Outl1ne\MenuBuilder\MenuBuilder;

class MenuItem extends Model
{
    /**
     * Attributes that can differ between locales. All others (ie position and type) are shared.
     */
    const TRANSLATABLE = ['name', 'value', 'target', 'enabled', 'data'];

    /**
     * Attributes that can be changed in the menu builder.
     */
    const STAGED = [...self::TRANSLATABLE, 'class', 'nestable', 'locales', 'translations'];

    protected $fillable = ['menu_id', 'name', 'value', 'class', 'target', 'parent_id', 'order', 'enabled', 'data', 'locales', 'translations'];

    protected $with = ['children'];

    protected $casts = [
        'enabled' => 'boolean',
        'data' => 'array'
    ];

    protected $appends = ['enabledClass', 'displayValue', 'fields'];

    /**
     * The locale whose values this instance has, see forLocale(). Not a database column.
     */
    public ?string $locale = null;

    public function __construct(array $attributes = [])
    {
        // Merged, so that they also apply to models that override $casts
        $this->mergeCasts(['locales' => 'array', 'translations' => 'array']);

        parent::__construct($attributes);
        $this->setTable(MenuBuilder::getMenuItemsTableName());
    }

    public function menu()
    {
        return $this->belongsTo(MenuBuilder::getMenuClass());
    }

    public function children()
    {
        return $this->hasMany(static::class, 'parent_id')->with('children')->orderBy('order');
    }

    public function itemsChildren($parentId)
    {
        return $this->whereParentId($parentId);
    }

    public function isInLocale(string $locale): bool
    {
        return in_array($locale, $this->locales ?? [], true);
    }

    /**
     * Returns a copy with the values and children of the given locale. Must not be saved.
     */
    public function forLocale(string $locale)
    {
        $item = $this->withValuesOf($locale);

        return $item->setRelation('children', $this->children
            ->filter(fn ($child) => $child->isInLocale($locale))
            ->map(fn ($child) => $child->forLocale($locale))
            ->values());
    }

    /**
     * Same as forLocale(), but with the children of all locales.
     */
    public function withValuesOf(string $locale)
    {
        $item = clone $this;
        $item->locale = $locale;

        foreach ($this->translations[$locale] ?? [] as $key => $value) {
            $item->{$key} = $key === 'data' ? array_merge((array) $item->data, $value) : $value;
        }

        return $item;
    }

    /**
     * Sets the values that were entered for one locale.
     *
     * Names and states are always kept per locale. Other values are shared, unless the locale already has
     * its own one or the change should only apply to it. Values that are the same as the shared one are not kept.
     */
    public function fillForLocale(array $values, string $locale, bool $onlyThisLocale = false)
    {
        if (array_key_exists('nestable', $values)) $this->nestable = $values['nestable'];

        if (array_key_exists('class', $values) && $values['class'] !== $this->class) {
            // Values of another type don't apply to the new one
            $this->class = $values['class'];
            $this->value = null;
            $this->data = [];
            $this->translations = array_map(fn ($own) => Arr::except($own, ['value', 'data']), $this->translations ?? []);
        }

        $translations = $this->translations ?? [];
        $own = $translations[$locale] ?? [];
        $isOnlyLocale = count($this->locales ?? []) < 2;

        $apply = function (array $values, array $shared, array $own, array $alwaysOwn = []) use ($isOnlyLocale, $onlyThisLocale) {
            foreach ($values as $key => $value) {
                $hasOwn = array_key_exists($key, $own);
                if ($this->isSameValue($hasOwn ? $own[$key] : $shared[$key] ?? null, $value)) continue;

                $keepOwn = $hasOwn || $onlyThisLocale || in_array($key, $alwaysOwn, true);
                if ($keepOwn && !$isOnlyLocale) $own[$key] = $value;
                else $shared[$key] = $value;

                if ($isOnlyLocale || $this->isSameValue($own[$key] ?? null, $shared[$key] ?? null)) unset($own[$key]);
            }

            return [$shared, $own];
        };

        if (array_key_exists('data', $values)) {
            $data = (array) $values['data'];
            $shared = (array) $this->data;

            // Values that were not sent again (ie of a removed field) are discarded
            if (!$onlyThisLocale) $shared = array_intersect_key($shared, $data);

            // ponytail: custom fields are compared by their top level key, so all fields of a panel are customised together
            [$this->data, $ownData] = $apply($data, $shared, $own['data'] ?? []);

            unset($own['data']);
            if ($ownData) $own['data'] = $ownData;
        }

        $attributes = Arr::only($values, ['name', 'value', 'target', 'enabled']);
        $shared = Arr::only($this->attributes, array_keys($attributes));

        foreach (['attributes', 'shared'] as $array) {
            if (array_key_exists('enabled', $$array)) $$array['enabled'] = (bool) $$array['enabled'];
        }

        [$shared, $own] = $apply($attributes, $shared, $own, ['name', 'enabled']);
        foreach ($shared as $key => $value) $this->{$key} = $value;

        $translations[$locale] = $own;
        $this->translations = array_filter($translations);

        return $this;
    }

    protected function isSameValue($a, $b): bool
    {
        return json_encode($a ?? '') === json_encode($b ?? '');
    }

    /**
     * Adds and removes locales. The values of removed locales are kept, so that they're restored when re-added.
     */
    public function setLocales(array $locales)
    {
        $this->locales = array_values(array_intersect($this->locales ?? [], $locales));
        foreach ($locales as $locale) $this->addLocale($locale);

        return $this;
    }

    /**
     * @param string|null $from The locale whose values are used, the shared ones by default.
     */
    public function addLocale(string $locale, ?string $from = null)
    {
        if ($this->isInLocale($locale)) return $this;

        $this->locales = [...($this->locales ?? []), $locale];

        $translations = $this->translations ?? [];
        if (isset($translations[$locale])) return $this;

        if ($from && isset($translations[$from])) {
            $translations[$locale] = $translations[$from];
            $this->translations = $translations;
        }

        if ($this->class && method_exists($this->class, 'localizeItem')) {
            $item = $this->withValuesOf($locale);
            $this->class::localizeItem($item, $locale);

            $values = Arr::only($item->getAttributes(), ['name', 'value', 'target', 'enabled']);
            $this->fillForLocale($values + ['data' => (array) $item->data], $locale, true);
        }

        return $this;
    }

    public function getEnabledClassAttribute()
    {
        return ($this->enabled) ? 'enabled' : 'disabled';
    }

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', 1);
    }

    public function getEnabledAttribute()
    {
        // Filter out already disabled menu items
        if (!$this->attributes['enabled']) return false;

        if (method_exists($this->class, 'getEnabledValue')) {
            return $this->class::getEnabledValue($this->value, $this->data, $this->locale);
        }

        return true;
    }

    public function getDisplayValueAttribute()
    {
        if (class_exists($this->class)) {
            return $this->class::getDisplayValue($this->value, $this->data, $this->locale);
        }
        return $this->value;
    }

    public function getTypeAttribute()
    {
        if (class_exists($this->class)) {
            return $this->class::getIdentifier($this->value);
        }
        return null;
    }

    public function getCustomValueAttribute()
    {
        if (class_exists($this->class)) {
            return $this->class::getValue($this->value, $this->data, $this->locale);
        }
        return $this->value;
    }

    public function getCustomDataAttribute()
    {
        if (class_exists($this->class)) {
            return $this->class::getData($this->data);
        }
        return $this->data;
    }

    public function getFieldsAttribute()
    {
        $fields = MenuBuilder::getFieldsFromMenuItemTypeClass($this->class);
        foreach ($fields as $field) {
            $field->resolve($this);
        }
        return $fields;
    }
}
