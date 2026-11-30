<template>
  <div id="menu-builder-field" class="relative py-3 o1-w-full">
    <menu-builder-header
      :locales="field.locales"
      :resourceId="resourceId"
      :activeLocale="selectedLocale"
      :prefillLocales="prefillLocales"
      :menuCount="field.menuCount"
      :showDuplicate="field.showDuplicate"
      :readonly="readonly"
      @addMenuItem="openAddModal"
      @changeLocale="setSelectedLocale"
      @copyItems="copyItems"
      @prefillLocale="prefillLocale"
    />

    <HelpText class="help-text-error o1-px-3 o1-pb-3" v-if="hasError">{{ firstError }}</HelpText>

    <!-- Displayed next to the save buttons, if they're always visible -->
    <Teleport :to="footer" :disabled="!footer">
      <HelpText v-if="changed" class="menu-builder-unsaved-changes o1-px-3 o1-pb-3" dusk="menu-builder-unsaved-changes">
        {{ __('novaMenuBuilder.unsavedChanges') }}
      </HelpText>
    </Teleport>

    <div class="py-6" v-if="loadingMenuItems">
      <loader class="text-60" />
    </div>

    <no-menu-items-placeholder
      :readonly="readonly"
      @onAddClick="openAddModal"
      v-if="!loadingMenuItems && !visibleItems.length"
    />

    <menu-builder
      v-if="!loadingMenuItems && visibleItems.length"
      :key="selectedLocale"
      @duplicateMenuItem="duplicateMenuItem"
      @editMenu="editMenu"
      @moveItem="moveItem"
      @removeMenu="removeMenu"
      @restoreItem="restoreItem"
      @saveMenuLocalState="saveMenuLocalState"
      :active-locale="selectedLocale"
      :locales="field.locales"
      :used-locales="usedLocales"
      :max-depth="field.maxDepth"
      :readonly="readonly"
      :value="visibleItems"
      @input="visibleItems = $event"
    />

    <template v-if="!readonly">
      <update-menu-item-modal
        :active-locale="selectedLocale"
        :locales="field.locales"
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
        @setOwnContent="setOwnContent"
        @updateItem="confirmItem"
      />

      <delete-menu-item-modal
        :itemToDelete="itemToDelete"
        :locales="field.locales"
        :showModal="showDeleteModal"
        @closeModal="closeModal"
        @confirmItemDelete="confirmItemDelete"
      />
    </template>
  </div>
</template>

<script>
import api from '../api';
import {
  findAncestors,
  findItem,
  findSiblings,
  getAttributes,
  hasOwnContent,
  isRemoved,
  markAsSaved,
  moveItem,
  project,
  restore,
  serialize,
  walk,
  walkVisible,
} from '../tree';
import { FormField, HandlesValidationErrors } from 'laravel-nova';
import MenuBuilderHeader from './core/MenuBuilderHeader';
import UpdateMenuItemModal from './modals/UpdateMenuItemModal';
import DeleteMenuItemModal from './modals/DeleteMenuItemModal';
import NoMenuItemsPlaceholder from './core/NoMenuItemsPlaceholder';
import HandlesCollapsibleState from '../mixins/HandlesCollapsibleState';

const clone = value => JSON.parse(JSON.stringify(value));

const toRequest = item => ({ ...getAttributes(item), id: item.isNew ? null : item.id });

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
      locales: [],
    },

    // Everything is kept here until the resource itself is saved
    items: null, // Items of all locales
    changed: false,
    newItemCount: 0,

    types: {}, // { [locale]: types }
    visibleItems: [], // Items of the selected locale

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

    this.resetNewItem();
    this.loadItems();
    this.loadTypes(this.selectedLocale);
  },

  computed: {
    // Overridden on Detail view
    readonly: () => false,

    loadingMenuItems() {
      return !this.items || !this.types[this.selectedLocale];
    },

    menuItemTypes() {
      return this.types[this.selectedLocale] || [];
    },

    // Locales that the menu has items in. Sub-items are only displayed if their parents are too.
    usedLocales() {
      const used = new Set((this.items || []).flatMap(item => item.locales));
      return Object.keys(this.field.locales).filter(locale => used.has(locale));
    },

    // Locales that have items, which the selected locale doesn't have
    prefillLocales() {
      return this.usedLocales.filter(locale => this.getMissingItems(locale).length);
    },

    newItemData() {
      const { id, children, fields, display, saved, data, translations, ownContent, ...newItem } = this.newItem;

      return {
        ...newItem,
        item: id ? toRequest(findItem(this.items, id)) : null,
        locale: this.selectedLocale,
        class: this.linkType.class || '',
        menu_id: this.resourceId,
        own_content: !!ownContent,
      };
    },
  },

  methods: {
    fill(formData) {
      if (!this.changed) return;

      formData.append(this.fieldAttribute, JSON.stringify(serialize(this.items)));
    },

    setSelectedLocale(locale) {
      this.selectedLocale = locale;
      this.loadTypes(locale);
      this.refresh();
    },

    refresh() {
      this.visibleItems = project(this.items || [], this.selectedLocale);
    },

    markAsChanged() {
      this.changed = true;
      this.refresh();
    },

    openAddModal() {
      this.update = false;
      this.resetNewItem();
      this.showAddModal = true;
    },

    closeModal() {
      this.showAddModal = false;
      this.showDeleteModal = false;
      this.resetNewItem();
    },

    async loadItems() {
      try {
        const { data } = await api.getItems(this.resourceId);

        this.items = markAsSaved(
          this.setMenuItemProperties(data, this.getMenuLocalState(), this.field.collapsedAsDefault)
        );
        this.refresh();
      } catch (e) {
        this.handleErrors(e);
      }
    },

    async loadTypes(locale) {
      if (this.types[locale]) return;

      try {
        const { data } = this.readonly ? { data: [] } : await api.getMenuItemTypes(this.resourceId, locale);
        this.types[locale] = Object.values(data);
      } catch (e) {
        this.handleErrors(e);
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
        movedFrom: null,
        children: (item.children || []).filter(child => !isRemoved(child)).map(child => this.cloneAsNew(child)),
      };
    },

    applyAttributes(item, { id, ...attributes }) {
      Object.assign(item, attributes);
    },

    moveItem({ id }) {
      // Would be removed together with it
      const parent = findAncestors(this.visibleItems, id).pop();
      if (parent && parent.status === 'deleted') return this.refresh();

      if (!moveItem(this.items, this.visibleItems, id, this.selectedLocale)) return;

      this.markAsChanged();
    },

    async editMenu({ id }) {
      try {
        const item = findItem(this.items, id);
        const parent = findAncestors(this.visibleItems, id).pop();
        const { data } = await api.resolve(toRequest(item), this.selectedLocale);

        this.update = true;
        this.newItem = {
          ...clone(item),
          ...data,
          originalLocales: [...item.locales],
          parentLocales: parent && [...parent.visibleLocales],
          ownContent: hasOwnContent(item, this.selectedLocale),
        };
        this.showAddModal = true;
        this.setLinkType(item.class);
      } catch (e) {
        this.handleErrors(e);
      }
    },

    removeMenu({ id }) {
      this.itemToDelete = findItem(this.items, id);
      this.showDeleteModal = true;
    },

    confirmItemDelete() {
      const { id } = this.itemToDelete;
      const siblings = findSiblings(this.items, id);
      const index = siblings.findIndex(item => item.id === id);

      let isSaved = false;
      walk([siblings[index]], item => (isSaved = isSaved || !item.isNew));

      if (isSaved) siblings[index].isDeleted = true;
      else siblings.splice(index, 1);

      this.markAsChanged();
      this.itemToDelete = null;
      this.showDeleteModal = false;
    },

    async restoreItem({ id }) {
      const item = findItem(this.items, id);
      const locale = this.selectedLocale;

      restore(item, locale);
      this.markAsChanged();

      // The saved display is outdated if the shared content was changed in the meantime. As the item is already
      // in the locale, prefilling it only returns how it's displayed.
      try {
        const { data } = await api.prefill([toRequest(item)], [locale]);
        if (item.locales.includes(locale)) item.display = { ...item.display, [locale]: data[0].display[locale] };
      } catch (e) {
        this.handleErrors(e);
      }
    },

    resetNewItem() {
      this.itemErrors = {};

      // Not all locales, as that would add the item to locales where the menu isn't used yet
      const locales = new Set([...this.usedLocales, this.selectedLocale]);

      this.newItem = {
        name: null,
        value: '',
        target: '_self',
        enabled: true,
        nestable: true,
        menu_id: this.resourceId,
        locales: Object.keys(this.field.locales).filter(locale => locales.has(locale)),
      };

      this.linkType = {};
    },

    async confirmItem() {
      if (this.isMenuItemUpdating) return;

      const { id } = this.newItem;

      try {
        this.isMenuItemUpdating = true;
        this.itemErrors = {};

        const { data } = await api.preview(this.newItemData);

        if (id) {
          this.applyAttributes(findItem(this.items, id), data);
        } else {
          this.items.push({
            ...data,
            id: this.newItemId(),
            isNew: true,
            children: [],
            classProp: [],
          });
        }

        this.markAsChanged();
        this.closeModal();
      } catch (e) {
        this.handleErrors(e);
      } finally {
        this.isMenuItemUpdating = false;
      }
    },

    // Returns the items of another locale, which the selected locale doesn't have
    getMissingItems(from) {
      const items = [];

      walkVisible(this.items || [], from, item => {
        if (!item.locales.includes(this.selectedLocale)) items.push(item);
      });

      return items;
    },

    // Adds the items of another locale to the selected one
    async prefillLocale(from) {
      const locale = this.selectedLocale;
      const items = this.getMissingItems(from);

      try {
        const { data } = await api.prefill(items.map(toRequest), [locale], from);

        items.forEach((item, i) => this.applyAttributes(item, data[i]));
        this.markAsChanged();

        Nova.info(
          this.__('novaMenuBuilder.localePrefilled', { count: items.length, locale: this.field.locales[locale] })
        );
      } catch (e) {
        this.handleErrors(e);
      }
    },

    async copyItems(menuId) {
      if (!this.items) return;

      try {
        const items = markAsSaved(this.setMenuItemProperties((await api.getItems(menuId)).data));

        this.items.push(...items.map(item => this.cloneAsNew(item)));
        this.markAsChanged();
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

    duplicateMenuItem({ id }) {
      const siblings = findSiblings(this.items, id);
      const index = siblings.findIndex(sibling => sibling.id === id);

      siblings.splice(index + 1, 0, this.cloneAsNew(siblings[index]));
      this.markAsChanged();
    },

    updateLinkModel(modelId) {
      this.newItem.value = modelId || '';
    },

    updateLinkType(linkType) {
      this.setLinkType(linkType);
      this.newItem.value = '';
      this.newItem.data = {};

      // The type is shared between locales, so they can't have separate content of another one
      if (this.update && linkType === this.newItem.class) {
        this.loadContent(hasOwnContent(this.newItem, this.selectedLocale));
      } else {
        this.newItem.ownContent = false;
      }
    },

    setOwnContent(ownContent) {
      // Starts with a copy of the shared content, including changes that were already made
      if (ownContent && !hasOwnContent(this.newItem, this.selectedLocale)) this.newItem.ownContent = true;
      else this.loadContent(ownContent);
    },

    // Replaces what's in the form, so that the content of one locale doesn't end up in the others or vice versa
    async loadContent(ownContent) {
      const newItem = this.newItem;
      newItem.ownContent = ownContent;

      try {
        this.isMenuItemUpdating = true;

        const item = toRequest(findItem(this.items, newItem.id));
        const { value, data, fields } = (await api.resolve(item, this.selectedLocale, !ownContent)).data;

        // Unless the type has been changed in the meantime
        if (this.linkType.class !== newItem.class) return;

        Object.assign(newItem, { value, data, fields, contentVersion: (newItem.contentVersion || 0) + 1 });
      } catch (e) {
        this.handleErrors(e);
        if (this.newItem === newItem) this.closeModal();
      } finally {
        this.isMenuItemUpdating = false;
      }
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

    // Changes that haven't been saved yet
    &.is-new {
      border-color: rgba(var(--colors-green-500));
    }

    &.is-edited {
      border-color: rgba(var(--colors-yellow-500));
    }

    &.is-deleted {
      border-color: rgba(var(--colors-red-500));

      .item-data,
      .menu-item-locales {
        opacity: 0.5;
      }

      .item-data > div {
        text-decoration: line-through;
      }
    }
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
