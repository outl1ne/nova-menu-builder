# Upgrading from Nova Menu Builder 8.0.5

Menu items are now saved together with the menu, when it's updated through Nova:

- Changing menu items requires permission to update the menu resource.
- The UI no longer uses the routes that create, update, delete, duplicate, reorder and copy menu items. The routes still exist, but logic added by overriding their controller methods is not run when saving through the UI. Use model events instead.
- If you've replaced the controller (`nova-menu.controller`), it must extend the package's `MenuController`, which has a new `previewMenuItem` method.
- Model events of menu items are now dispatched inside Nova's database transaction. Use `$afterCommit` on observers that, for example, clear caches.

# Upgrading from Nova Menu Builder 6.X to 7.0

## Major changes

Nova 3 will not work with version 7.0. Only Nova 4 is now supported.

Due to our company's rebranding, the package namespace has changed from OptimistDigital to Outl1ne.
