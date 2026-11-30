# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [10.0.0] - 01-12-2026

See [UPGRADING](UPGRADING.md) for the breaking changes.

### Added

- Menu items can be in multiple locales. Their content is shared between them, unless a locale has separate content.
- Moving a menu item now moves it in all of its locales
- Menu item rows display the locales that the item is in, unless it's in all of them, and those with separate content
- Sub-items keep their locales when their parent is removed from one, and are hidden there until it's added again
- Menu items that were added, changed or removed are highlighted until the menu is saved, and removed items can be restored
- A locale can be pre-filled with the menu items of another one
- Added `localizeItem` to menu item types, which is called when an item is added to a locale
- Saving is now rejected if the menu has been changed by someone else in the meantime

### Changed

- **Breaking:** The package is now `versioon/nova-menu-builder` and its namespace is `Versioon\MenuBuilder`. The old `Outl1ne\MenuBuilder` names are deprecated aliases until 11.0, see [UPGRADING](UPGRADING.md)
- **Breaking:** The `locale` column of menu items was replaced with `locales` and `translations`, see [UPGRADING](UPGRADING.md)
- **Breaking:** Removed the routes that create, update, delete, duplicate, reorder and copy menu items
- The type (slug) of a menu can no longer be changed after it's created
- Menu items can only be copied from other menus, use the new locale options within the same menu
- Menu items can no longer be changed on the Detail view
- Changes made to menu items on the Update view are now staged and only saved together with the menu
- Value select and menu item rows now follow Nova's theme colors
- The Update view now displays the menu's fields and menu items side by side, with the save buttons always visible
- The menu item modal now separates what's shared between locales from what can differ between them
- Locales are now displayed as a button group, which wraps instead of scrolling
- The default sidebar icon is now `bars-4` instead of `adjustments`
- Menu item rows are more compact and the menu items panel has a max width on the Detail view

### Fixed

- Fixed dark mode styles of menu item rows never applying
- Fixed custom field values getting lost when submitting the menu item form using the Enter key
- Fixed server error when creating a menu item without choosing a type
- Duplicated menu items now keep their `nestable` value

## [8.0.5] - 30-11-2026

### Fixed

- Fixed deprecation of implicitly nullable parameters in `MenuBuilderField`
- Fixed deprecation of `Request::get()` in symfony/http-foundation 7.4

## [8.0.4] - 19-12-2025

### Fixed

- Fixed the menu item modal's cancel button
- Fixed the type of a menu item not being changeable
- Fixed the menu item modal not closing with the Escape key

## [8.0.3] - 12-12-2025

### Fixed

- Fixed the target of a menu item not being changed

## [8.0.2] - 30-09-2025

### Fixed

- Fixed menu items not being created due to a "type required" error
- Fixed nested menu items not being displayed after refreshing
- Fixed button styles and icons

## [8.0.1] - 22-09-2025

### Fixed

- Fixed an error when the menu builder field is created

## [8.0.0] - 08-09-2025

### Changed

- **Breaking:** Added Nova 5 support and dropped Nova 4 support

## [7.1.10] - 09-06-2026

### Fixed

- Fixed menu items not being reorderable on the same level

## [7.1.9] - 31-12-2024

### Changed

- Fixed JS TypeError (thanks to [@Fayne](https://github.com/Fayne))
- Updated packages

## [7.1.8] - 07-11-2024

### Added

- Added custom locale display config options (thanks to [@Gertiozuni](https://github.com/Gertiozuni))

### Changed

- Multiselect dropdown blocking whole viewport on second re-open fixed
- Updated packages

## [7.1.7] - 09-09-2024

### Changed

- Fixed broken layout with too many locales (thanks to [@Gertiozuni](https://github.com/Gertiozuni))
- Made controller customizable (thanks to [@LTKort](https://github.com/LTKort))
- Misc UI fixes (thanks to [@LTKort](https://github.com/LTKort))
- Updated packages

## [7.1.6] - 20-03-2024

### Changed

- Fixed menu item duplication action (thanks to [@TriStarRiT](https://github.com/TriStarRiT))
- Updated packages

## [7.1.5] - 29-01-2024

### Changed

- Fixed missing Nova button styles (thanks to [@Senexis](https://github.com/Senexis))
- Updated packages

## [7.1.4] - 05-01-2024

### Changed

- Bumped packages
- Fixed an issue where add menu item buttons were not visible. [#186]

## [7.1.3] - 10-08-2023

### Changed

- Replaced references to default Menu with configurable Menu

## [7.1.2] - 10-08-2023

### Added

- Added Turkish translations (thanks to [@thecaliskan](https://github.com/thecaliskan))

### Changed

- Hide empty menus when selecting menus to copy from
- Fixed fields not displaying full width and labels in Nova 4.26 and greater
- Fixed missing dark field background on dark mode
- Bump packages

## [7.1.1] - 16-01-2023

### Changed

- Bumped packages

## [7.1.0] - 21-10-2022

### Added

- Custom menu items now have `getEnabledValue` function available. [#75]
  - You can use this to override the enabled value set in database.
    Useful when dealing with relationships inside menu items that might of have been deleted.

### Changed

- Updated the width of fields inside menu modal [#162]

## [7.0.5] - 15-09-2022

### Changed

- `nova_get_menus` now eagerloads menu items.

## [7.0.14] - 13-09-2022

### Changed

- Misc UI fixes and improvements

## [7.0.13] - 12-09-2022

### Changed

- Misc UI fixes and improvements
- Updated packages

## [7.0.12] - 31-08-2022

### Added

- Added `title`, `icon`, `hideMenu` functions to `MenuBuilder` class to help customize sidebar menu.
- Added `nova_get_menu_by_id` helper. (thanks to [@ttungbmt](https://github.com/ttungbmt))

### Changed

- Removed `overflow-hidden` from UpdateModel. Fixes an issue where dropdown fields were cut-off.

## [7.0.11] - 29-08-2022

### Changed

- Fixed a rare UI issue with menu builder field width

## [7.0.10] - 09-08-2022

### Changed

- Fixed an issue where static-url type menu item did not display `URL` field.

## [7.0.9] - 27-07-2022

### Changed

- Move "open in tab/window" field before custom fields

## [7.0.8] - 27-07-2022

### Added

- Added value emit event to "name" field

### Changed

- Fixed some validation errors
- Made fields stacked for a cleaner look
- Updated packages

## [7.0.7] - 21-07-2022

### Added

- Added support for `->rules()`, `->updateRules()`, `->creationRules()` for fields in `getFields()`

### Changed

- Updated packages

## [7.0.6] - 17-05-2022

### Changed

- Fix migrations

## [7.0.5] - 13-05-2022

### Changed

- Revert PHP restriction to 8.0

## [7.0.4] - 13-05-2022

### Changed

- Fixed migrations rollback crashing
- Updated packages

## [7.0.3] - 29-04-2022

### Changed

- Removed TailwindCSS
- Fixed Menus view not having a title
- Updated packages

## [7.0.2] - 22-04-2022

### Changed

- Fixed linkType undefined error (thanks to [@stepanenko3](https://github.com/stepanenko3))
- Fixed custom menu item with 'select' type not working

## [7.0.1] - 21-04-2022

### Changed

- Fixed light/dark mode support

## [7.0.0] - 21-04-2022

Initial Nova 4 compatible release. Still a beta and there may be bugs and visual issues.

### Added

- Added Nova 4 support (huge thanks to [@stepanenko3](https://github.com/stepanenko3))
- Added nestable option (huge thanks to [@stepanenko3](https://github.com/stepanenko3))

### Changed

- Renamed namespaces from OptimistDigital to Outl1ne
- Dropped PHP 7.X support
- Dropped Nova 3.X support
- Updated packages
