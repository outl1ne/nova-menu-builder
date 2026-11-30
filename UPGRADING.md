# Upgrading from Nova Menu Builder 8 to 10

## The package moved to Versioon

- Replace `outl1ne/nova-menu-builder` with `versioon/nova-menu-builder` in `composer.json`.
- Replace `Outl1ne\MenuBuilder\` with `Versioon\MenuBuilder\` in your code and the published `config/nova-menu.php`. The old names keep working as aliases, which log a deprecation when used, and will be removed in 11.0.
- Run `php artisan migrate`. It renames the types (`class` column) of existing menu items.
- **Aliases don't apply where class names are compared as strings.** Models are now instances of the `Versioon` classes, so policies (`Gate::policy()`, `$policies`) registered for the old names, especially the `Menu` model, **no longer apply** until they're updated. The same goes for morph maps, the `$model` of Nova resources, `eloquent.*` event names and comparisons like `$item->class === MenuItemTextType::class`.

## Menu items can be in multiple locales

Run `php artisan migrate`. It replaces the `locale` column of menu items with `locales` (JSON array) and `translations` (JSON object with the names and separate content of each locale). Existing items stay in the locale that they're in. They aren't merged, as it can't be known which items are equivalent.

- If the `locale` column has an index, drop it first when using SQLite.
- Replace queries like `->where('locale', 'en')` with `->whereJsonContains('locales', 'en')` and use `$item->forLocale('en')` to get the item's values in that locale. Items that were retrieved from the database have the shared values and their `locale` is `null`.
- When creating items, set `locales` instead of `locale`. Items without any locales are not displayed.
- The output of `formatForAPI`, `nova_get_menus`, `nova_get_menu_by_slug` and `nova_get_menu_by_id` has the same structure as before, but an item now has the same ID in all locales.
- `enabled` of disabled items is now `false` instead of `0`.

## Menu items are saved together with the menu

- Changing menu items requires permission to update the menu resource.
- The routes and controller methods that create, update, delete, duplicate, reorder and copy menu items were removed. Use model events instead of overriding them.
- If you've replaced the controller (`nova-menu.controller`), it must extend the package's `MenuController`.
- Model events of menu items are now dispatched inside Nova's database transaction. Use `$afterCommit` on observers that, for example, clear caches.
- The type (`slug`) of a menu can only be chosen when creating it and isn't sent when updating. If you've extended `MenuResource`, get it from the model instead, ie in `afterValidation`.
- The `updated_at` of a menu is now also changed when its items are, so that Nova can detect conflicting changes.

# Upgrading from Nova Menu Builder 6.X to 7.0

## Major changes

Nova 3 will not work with version 7.0. Only Nova 4 is now supported.

Due to our company's rebranding, the package namespace has changed from OptimistDigital to Outl1ne.
