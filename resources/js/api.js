export default {
  async getMenus(params) {
    return Nova.request().get(`/nova-vendor/nova-menu/menus`, { params });
  },

  async getItems(menuId, locale) {
    return Nova.request().get(`/nova-vendor/nova-menu/menu/${menuId}`, { params: { locale } });
  },

  // Validates the item and returns what it would look like, without saving it
  async preview(menuItemId, menuItem) {
    const path = menuItemId ? `${menuItemId}/preview` : 'preview';
    return Nova.request().post(`/nova-vendor/nova-menu/items/${path}`, menuItem);
  },

  async getMenuItemTypes(menuId, locale) {
    return Nova.request().get(`/nova-vendor/nova-menu/menu-item-types/${menuId}`, { params: { locale } });
  },
};
