<?php

namespace Versioon\MenuBuilder\Models;

use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Model;
use Versioon\MenuBuilder\MenuBuilder;

class MenuItem extends Model
{
    /**
     * Attributes that can differ between locales. All others (ie position, type and state) are shared.
     */
    const TRANSLATABLE = ['name', ...self::CONTENT];

    /**
     * Attributes that are either all shared or all separate in a locale.
     */
    const CONTENT = ['value', 'data'];

    /**
     * Attributes that can be changed in the menu builder.
     */
    const STAGED = [...self::TRANSLATABLE, 'class', 'target', 'enabled', 'nestable', 'locales', 'translations'];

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

        $own = Arr::only($this->translations[$locale] ?? [], self::TRANSLATABLE);

        foreach ($own as $key => $value) {
            // Separate content always includes the value. Without it, only some of the data differs from the shared one.
            $isPartial = $key === 'data' && !array_key_exists('value', $own);
            $item->{$key} = $isPartial ? array_merge((array) $item->data, (array) $value) : $value;
        }

        return $item;
    }

    /**
     * Whether the locale has separate content, instead of the one that's shared between locales.
     */
    public function hasOwnContent(string $locale): bool
    {
        return (bool) Arr::only($this->translations[$locale] ?? [], self::CONTENT);
    }

    /**
     * Sets the values that were entered for one locale.
     *
     * Names are always kept per locale. The content is shared with all locales that don't have their own,
     * or only set for this one. Separate content that's no longer wanted is removed.
     */
    public function fillForLocale(array $values, string $locale, bool $ownContent = false)
    {
        foreach (['target', 'enabled', 'nestable'] as $key) {
            if (array_key_exists($key, $values)) $this->{$key} = $values[$key];
        }

        if (array_key_exists('class', $values) && $values['class'] !== $this->class) {
            // Content of another type doesn't apply to the new one
            $this->class = $values['class'];
            $this->value = null;
            $this->data = [];
            $this->translations = array_map(fn ($own) => Arr::except($own, self::CONTENT), $this->translations ?? []);
        }

        $translations = $this->translations ?? [];
        $own = $translations[$locale] ?? [];
        // The only locale sets the shared values, unless it has separate ones. Then the shared values are those of removed locales.
        $isOnlyLocale = count($this->locales ?? []) < 2;

        if (array_key_exists('name', $values)) {
            if ($isOnlyLocale && !array_key_exists('name', $own)) $this->name = $values['name'];
            elseif ($this->isSameValue($this->attributes['name'] ?? null, $values['name'])) unset($own['name']);
            else $own['name'] = $values['name'];
        }

        if ($content = Arr::only($values, self::CONTENT)) {
            $ownContent = $ownContent && (!$isOnlyLocale || $this->hasOwnContent($locale));
            $current = $ownContent ? $own : ['value' => $this->attributes['value'] ?? null, 'data' => $this->data];

            if (array_key_exists('data', $content)) {
                $content['data'] = $this->keepUnchanged((array) ($current['data'] ?? []), (array) $content['data']);
            }

            if (array_key_exists('value', $content) && $this->isSameValue($current['value'] ?? null, $content['value'])) {
                $content['value'] = $current['value'] ?? null;
            }

            $own = $ownContent ? array_merge($own, $content) : Arr::except($own, self::CONTENT);
            if (!$ownContent) foreach ($content as $key => $value) $this->{$key} = $value;
        }

        $translations[$locale] = $own;
        $this->translations = array_filter($translations);

        return $this;
    }

    /**
     * Returns the new values, but keeps the current ones where forms can't tell them apart (ie empty and missing ones).
     */
    protected function keepUnchanged(array $current, array $values): array
    {
        foreach ($values as $key => $value) {
            if (!$this->isSameValue($current[$key] ?? null, $value)) $current[$key] = $value;
        }

        return array_intersect_key($current, $values);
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
            $content = $item->only(self::CONTENT);
            $this->class::localizeItem($item, $locale);

            $values = Arr::only($item->getAttributes(), ['name', 'value']);
            $isLocalized = !$this->isSameValue($content, $item->only(self::CONTENT));
            $this->fillForLocale($values + ['data' => (array) $item->data], $locale, $isLocalized || $this->hasOwnContent($locale));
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
