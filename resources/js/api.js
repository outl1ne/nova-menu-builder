export default {
  async getMenus(params) {
    return Nova.request().get(`/nova-vendor/nova-menu/menus`, { params });
  },

  // Returns the items of all locales
  async getItems(menuId) {
    return Nova.request().get(`/nova-vendor/nova-menu/menu/${menuId}`);
  },

  // Returns the values and fields of an item in one locale, optionally with the shared content
  async resolve(item, locale, shared = false) {
    return Nova.request().post(`/nova-vendor/nova-menu/items/resolve`, { item, locale, shared });
  },

  // Validates the item and returns what it would look like, without saving it
  async preview(menuItem) {
    return Nova.request().post(`/nova-vendor/nova-menu/items/preview`, menuItem);
  },

  // Returns what the items would look like if they were added to the locales, without saving them
  async prefill(items, locales, from) {
    return Nova.request().post(`/nova-vendor/nova-menu/items/prefill`, { items, locales, from });
  },

  async getMenuItemTypes(menuId, locale) {
    return Nova.request().get(`/nova-vendor/nova-menu/menu-item-types/${menuId}`, { params: { locale } });
  },
};
