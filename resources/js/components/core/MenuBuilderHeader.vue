<template>
  <div id="menu-builder-header" v-if="showLocales || !readonly">
    <div class="locale-selection" role="group" :aria-label="__('novaMenuBuilder.locale')" v-if="showLocales">
      <button
        v-for="locale of Object.keys(locales)"
        :key="locale"
        type="button"
        :class="{ 'is-active': activeLocale === locale }"
        :aria-pressed="activeLocale === locale ? 'true' : 'false'"
        @click.prevent="$emit('changeLocale', locale)"
      >
        <span v-html="getLocaleDisplay(locale)" />
      </button>
    </div>

    <div class="menu-builder-actions" v-if="!readonly">
      <Button
        variant="outline"
        state="default"
        icon="duplicate"
        @click.prevent="showCopyModal = true"
        v-if="showCopyButton && showDuplicate"
      />

      <Button
        :title="__('novaMenuBuilder.addMenuItem')"
        class="whitespace-nowrap"
        variant="solid"
        state="default"
        :label="__('novaMenuBuilder.addMenuItem')"
        @click.prevent="$emit('addMenuItem')"
      />
    </div>

    <copy-menu-items-modal
      v-if="!readonly"
      :resourceId="resourceId"
      :activeLocale="activeLocale"
      :locales="locales"
      :showModal="showCopyModal"
      :menuCount="menuCount"
      @closeModal="showCopyModal = false"
      @copyItems="$emit('copyItems', $event)"
    />
  </div>
</template>

<script>
import CopyMenuItemsModal from '../modals/CopyMenuItemsModal';
import { Button } from 'laravel-nova-ui';

export default {
  components: { CopyMenuItemsModal, Button },

  props: ['locales', 'activeLocale', 'resourceId', 'menuCount', 'showDuplicate', 'readonly'],

  data: () => ({
    showCopyModal: false,
  }),

  computed: {
    showLocales() {
      return Object.keys(this.locales).length > 1;
    },

    showCopyButton() {
      // If only 1 locale and 1 menu, don't show the button
      return this.showLocales || this.menuCount > 1;
    },
  },

  methods: {
    getLocaleDisplay(locale) {
      const customDisplay = Nova.config('customLocaleDisplay');

      if (customDisplay && customDisplay[locale]) {
        return customDisplay[locale];
      }

      const name = this.locales[locale];

      // ie "English (en)", but just "EN" instead of "EN (en)"
      return String(name).toLowerCase() === locale.toLowerCase() ? name : `${name} (${locale})`;
    },
  },
};
</script>

<style lang="scss">
#menu-builder-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  padding: 0 12px 12px;

  .menu-builder-actions {
    display: flex;
    gap: 8px;
  }

  .locale-selection {
    display: flex;
    flex-wrap: wrap;
    gap: 2px;
    margin-right: auto;
    padding: 3px;
    border-radius: 6px;
    background-color: rgba(var(--colors-gray-100));

    .dark & {
      background-color: rgba(var(--colors-gray-900));
    }

    button {
      height: 30px;
      padding: 0 12px;
      border-radius: 4px;
      color: rgba(var(--colors-gray-500));
      font-size: 14px;
      font-weight: 700;
      white-space: nowrap;

      &:hover {
        color: rgba(var(--colors-gray-700));
      }

      &:focus-visible {
        outline: 2px solid rgba(var(--colors-primary-500));
      }

      .dark & {
        color: rgba(var(--colors-gray-400));

        &:hover {
          color: rgba(var(--colors-gray-200));
        }
      }

      &.is-active,
      .dark &.is-active {
        color: rgba(var(--colors-primary-500));
      }

      &.is-active {
        background-color: #fff;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);

        .dark & {
          background-color: rgba(var(--colors-gray-700));
        }
      }
    }
  }
}
</style>
