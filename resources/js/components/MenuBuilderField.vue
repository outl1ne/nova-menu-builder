<template>
  <div id="menu-builder-field" class="relative py-3 o1-w-full">
    <menu-builder-header
      :locales="field.locales"
      :resourceId="resourceId"
      :activeLocale="selectedLocale"
      :menuCount="field.menuCount"
      :showDuplicate="field.showDuplicate"
      :readonly="readonly"
      @addMenuItem="openAddModal"
      @changeLocale="setSelectedLocale"
      @copyItems="copyItems"
    />

    <HelpText class="help-text-error o1-px-3 o1-pb-3" v-if="hasError">{{ firstError }}</HelpText>

    <!-- Displayed next to the save buttons, if they're always visible -->
    <Teleport :to="footer" :disabled="!footer">
      <HelpText
        v-if="hasUnsavedChanges"
        class="menu-builder-unsaved-changes o1-px-3 o1-pb-3"
        dusk="menu-builder-unsaved-changes"
      >
        {{ __('novaMenuBuilder.unsavedChanges') }}
      </HelpText>
    </Teleport>

    <div class="py-6" v-if="loadingMenuItems">
      <loader class="text-60" />
    </div>

    <no-menu-items-placeholder
      :readonly="readonly"
      @onAddClick="openAddModal"
      v-if="!loadingMenuItems && !menuItems.length"
    />

    <menu-builder
      v-if="!loadingMenuItems && menuItems.length"
      :key="selectedLocale"
      @duplicateMenuItem="duplicateMenuItem"
      @editMenu="editMenu"
      @onMenuChange="markAsChanged"
      @removeMenu="removeMenu"
      @saveMenuLocalState="saveMenuLocalState"
      :max-depth="field.maxDepth"
      :readonly="readonly"
      :value="menuItems"
      @input="menuItems = $event"
    />

    <template v-if="!readonly">
      <update-menu-item-modal
        :max-depth="field.maxDepth"
        :linkType="linkType"
        :menuItemTypes="menuItemTypes"
        :newItem="newItem"
        :resourceId="resourceId"
        :resourceName="resourceName"
        :showModal="showAddModal"
        :update="update"
        :errors="itemErrors"
        :isMenuItemUpdating="isMenuItemUpdating"
        @closeModal="closeModal"
        @confirmItemCreate="confirmItem"
        @onLinkModelUpdate="updateLinkModel"
        @onLinkTypeUpdate="updateLinkType"
        @updateItem="confirmItem"
      />

      <delete-menu-item-modal
        :itemToDelete="itemToDelete"
        :showModal="showDeleteModal"
        @closeModal="closeModal"
        @confirmItemDelete="confirmItemDelete"
      />
    </template>
  </div>
</template>

<script>
import api from '../api';
import { FormField, HandlesValidationErrors } from 'laravel-nova';
import MenuBuilderHeader from './core/MenuBuilderHeader';
import UpdateMenuItemModal from './modals/UpdateMenuItemModal';
import DeleteMenuItemModal from './modals/DeleteMenuItemModal';
import NoMenuItemsPlaceholder from './core/NoMenuItemsPlaceholder';
import HandlesCollapsibleState from '../mixins/HandlesCollapsibleState';

const clone = value => JSON.parse(JSON.stringify(value));

export default {
  mixins: [FormField, HandlesValidationErrors, HandlesCollapsibleState],

  props: ['resourceName', 'resourceId', 'field'],

  components: {
    MenuBuilderHeader,
    NoMenuItemsPlaceholder,
    DeleteMenuItemModal,
    UpdateMenuItemModal,
  },

  data: () => ({
    isMenuItemUpdating: false,
    selectedLocale: void 0,
    showDeleteModal: false,
    showAddModal: false,
    itemToDelete: null,
    update: false,
    linkType: {},
    itemErrors: {},
    newItem: {
      name: null,
      value: '',
      target: '_self',
      menu_id: null,
      enabled: true,
      nestable: true,
      classProp: [],
    },

    // Everything is kept here until the resource itself is saved
    // { [locale]: { items, types, deleted, changed } }
    staged: {},
    newItemCount: 0,

    footer: null,
  }),

  beforeMount() {
    // Set starting locale
    this.selectedLocale = Object.keys(this.field.locales)[0];
  },

  async mounted() {
    // Fix classes on Detail view
    this.$parent.$el.classList.remove('py-3', 'px-6');

    const editor = this.$el.closest('.menu-editor');
    if (editor) this.footer = editor.closest('form').lastElementChild;

    this.loadLocale(this.selectedLocale);
  },

  computed: {
    // Overridden on Detail view
    readonly: () => false,

    loadingMenuItems() {
      return !this.staged[this.selectedLocale];
    },

    hasUnsavedChanges() {
      return Object.values(this.staged).some(state => state.changed);
    },

    menuItems: {
      get() {
        return this.loadingMenuItems ? [] : this.staged[this.selectedLocale].items;
      },
      set(items) {
        this.staged[this.selectedLocale].items = items;
      },
    },

    menuItemTypes() {
      return this.loadingMenuItems ? [] : this.staged[this.selectedLocale].types;
    },

    newItemData() {
      const { children, fields, changes, ...newItem } = this.newItem;

      return {
        ...newItem,
        locale: this.selectedLocale,
        class: this.linkType.class || '',
        menu_id: this.resourceId,
      };
    },
  },

  methods: {
    fill(formData) {
      const changed = Object.entries(this.staged).filter(([locale, state]) => state.changed);
      if (!changed.length) return;

      const payload = changed.map(([locale, { items, deleted }]) => [
        locale,
        { items: this.serializeItems(items), deleted },
      ]);

      formData.append(this.fieldAttribute, JSON.stringify(Object.fromEntries(payload)));
    },

    serializeItems(items) {
      return items.map(item => ({
        id: item.isNew ? null : item.id,
        source_id: item.source_id,
        changes: item.changes,
        children: this.serializeItems(item.children || []),
      }));
    },

    setSelectedLocale(locale) {
      this.selectedLocale = locale;
      this.loadLocale(locale);
    },

    openAddModal() {
      this.update = false;
      this.showAddModal = true;
    },

    closeModal() {
      this.showAddModal = false;
      this.showDeleteModal = false;
      this.resetNewItem();
    },

    async loadLocale(locale) {
      if (this.staged[locale]) return;

      try {
        const [items, types] = await Promise.all([
          api.getItems(this.resourceId, locale),
          this.readonly ? { data: [] } : api.getMenuItemTypes(this.resourceId, locale),
        ]);

        // Could've been loaded (and changed) already when the same locale was selected repeatedly
        if (this.staged[locale]) return;

        this.staged[locale] = {
          items: this.setMenuItemProperties(
            Object.values(items.data),
            this.getMenuLocalState(),
            this.field.collapsedAsDefault
          ),
          types: Object.values(types.data),
          deleted: [],
          changed: false,
        };
      } catch (e) {
        this.handleErrors(e);
      }
    },

    markAsChanged() {
      this.staged[this.selectedLocale].changed = true;
    },

    // Returns the list that the item is in
    findSiblings(items, id) {
      if (items.some(item => item.id === id)) return items;

      for (const item of items) {
        const siblings = this.findSiblings(item.children || [], id);
        if (siblings) return siblings;
      }
    },

    newItemId() {
      return `new-${++this.newItemCount}`;
    },

    cloneAsNew(item) {
      return {
        ...clone(item),
        id: this.newItemId(),
        isNew: true,
        source_id: item.isNew ? item.source_id : item.id,
        children: (item.children || []).map(child => this.cloneAsNew(child)),
      };
    },

    editMenu(item) {
      this.update = true;
      this.newItem = clone(item);
      this.showAddModal = true;
      this.setLinkType(item.class);
    },

    removeMenu(item) {
      this.itemToDelete = item;
      this.showDeleteModal = true;
    },

    confirmItemDelete() {
      const siblings = this.findSiblings(this.menuItems, this.itemToDelete.id);
      const [removed] = siblings.splice(
        siblings.findIndex(item => item.id === this.itemToDelete.id),
        1
      );

      const stageDelete = item => {
        if (!item.isNew) this.staged[this.selectedLocale].deleted.push(item.id);
        (item.children || []).forEach(stageDelete);
      };
      stageDelete(removed);

      this.markAsChanged();
      this.itemToDelete = null;
      this.showDeleteModal = false;
    },

    resetNewItem() {
      this.itemErrors = {};

      this.newItem = {
        name: null,
        value: '',
        target: '_self',
        enabled: true,
        nestable: true,
        menu_id: this.resourceId,
      };

      this.linkType = {};
    },

    async confirmItem() {
      if (this.isMenuItemUpdating) return;

      const { id, isNew } = this.newItem;
      const state = this.staged[this.selectedLocale];

      try {
        this.isMenuItemUpdating = true;
        this.itemErrors = {};

        const { item, changes } = (await api.preview(isNew ? null : id, this.newItemData)).data;

        if (id) {
          const existing = this.findSiblings(state.items, id).find(item => item.id === id);
          Object.assign(existing, item, { id, children: existing.children, changes });
        } else {
          state.items.push({ ...item, id: this.newItemId(), isNew: true, children: [], classProp: [], changes });
        }

        state.changed = true;
        this.closeModal();
      } catch (e) {
        this.handleErrors(e);
      } finally {
        this.isMenuItemUpdating = false;
      }
    },

    async copyItems({ menuId, locale }) {
      const target = this.staged[this.selectedLocale];
      if (!target) return;

      try {
        // Prefer the staged items, so that the copy matches what's displayed
        const isThisMenu = String(menuId) === String(this.resourceId);
        const items =
          isThisMenu && this.staged[locale]
            ? this.staged[locale].items
            : this.setMenuItemProperties(Object.values((await api.getItems(menuId, locale)).data));

        target.items.push(...items.map(item => this.cloneAsNew(item)));
        target.changed = true;
      } catch (e) {
        this.handleErrors(e);
      }
    },

    handleErrors(e) {
      const errors = e.response && e.response.data && e.response.data.errors;

      if (errors) {
        this.itemErrors = errors;
        Object.values(errors).map(error => Nova.error(error));
      } else {
        console.error(e);
        Nova.error(this.__('novaMenuBuilder.serverError'));
      }
    },

    duplicateMenuItem(item) {
      const siblings = this.findSiblings(this.menuItems, item.id);
      const index = siblings.findIndex(sibling => sibling.id === item.id);

      siblings.splice(index + 1, 0, this.cloneAsNew(item));
      this.markAsChanged();
    },

    updateLinkModel(modelId) {
      this.newItem.value = modelId || '';
    },

    updateLinkType(linkType) {
      this.setLinkType(linkType);
      this.newItem.value = '';
      this.newItem.data = {};
    },

    setLinkType(linkType) {
      // Cloned, because the modal and its fields modify the field objects
      this.linkType = clone(this.menuItemTypes.find(type => type.class === linkType) || {});
    },
  },
};
</script>

<style lang="scss">
// Nova's panel (heading and card) around the field, unless it contains other fields too
div:not(.menu-editor-box):has(> div > #menu-builder-field:only-child),
#menu-builder-field {
  max-width: 768px;
  margin-left: auto;
  margin-right: auto;
}

[dusk='nova-menus-detail-component'] #menu-builder-field {
  margin-top: -8px;
  margin-bottom: -8px;
}

#menu-builder-field {
  .menu-button {
    position: absolute;
    right: -12px;
    margin-top: -72px;
  }

  .nestable {
    position: relative;

    .nestable-list {
      margin: 0;
      padding: 0 0 0 28px;
      list-style-type: none;
    }

    > .nestable-list {
      padding: 0;
    }

    .nestable-item,
    .nestable-item-copy {
      margin: 4px 0 0;
    }

    .nestable-item:first-child,
    .nestable-item-copy:first-child {
      margin-top: 0;
    }

    .nestable-item .nestable-list,
    .nestable-item-copy .nestable-list {
      margin-top: 4px;
    }

    .nestable-item {
      position: relative;
    }
  }

  .handle {
    width: 100%;
    padding: 0 6px;
    height: 34px;
  }

  .nestable-item.is-dragging .nestable-list {
    pointer-events: none;
  }

  .nestable-item.is-dragging * {
    opacity: 0;
    filter: alpha(opacity=0);
  }

  .nestable-item.is-dragging:before {
    content: ' ';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: rgba(106, 127, 233, 0.274);
    border: 1px dashed rgb(73, 100, 241);
    -webkit-border-radius: 5px;
    border-radius: 5px;
  }

  .nestable-drag-layer {
    position: fixed;
    top: 0;
    left: 0;
    z-index: 100;
    pointer-events: none;
  }

  .nestable-drag-layer > .nestable-list {
    position: absolute;
    top: 0;
    left: 0;
    padding: 0;
    background-color: rgba(106, 127, 233, 0.274);
  }

  .nestable [draggable='true'] {
    cursor: move;
  }

  .disabled {
    opacity: 0.5;
  }

  .btn-cascade-open {
    transform: rotate(180deg);
    transform-origin: center center;
  }

  .hide-cascade > ol {
    display: none;
  }
}
</style>
