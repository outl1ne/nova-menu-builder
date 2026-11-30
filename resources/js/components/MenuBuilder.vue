<template>
  <vue-nestable
    :value="value"
    :max-depth="maxDepth"
    @input="$emit('input', $event)"
    @change="(item, { pathTo }) => pathTo && $emit('moveItem', item)"
    :hooks="{
      beforeMove: beforeMove,
    }"
    class="px-3"
    classProp="classProp"
  >
    <template v-slot="{ item }">
      <component
        :is="readonly || item.status === 'deleted' ? 'div' : 'vue-nestable-handle'"
        :title="statusLabels[item.status]"
        class="handle o1-flex o1-items-center o1-justify-between o1-border o1-rounded o1-border-gray-200 dark:o1-border-gray-700 hover:o1-bg-gray-50 dark:hover:o1-bg-gray-900"
        :class="item.status && `is-${item.status}`"
      >
        <div class="item-data o1-flex o1-items-center o1-min-w-0" :class="{ 'o1-pl-2': !hasChildren(item) }">
          <button
            v-if="hasChildren(item)"
            type="button"
            class="menu-item-button o1-mr-1.5"
            :aria-label="item.name"
            :aria-expanded="isCascadeOpen(item) ? 'true' : 'false'"
            @click.prevent="toggleMenuChildrenCascade(item)"
            @mousedown.stop
          >
            <Icon :name="isCascadeOpen(item) ? 'chevron-down' : 'chevron-right'" type="micro" />
          </button>

          <div
            class="o1-text-sm o1-font-bold o1-text-gray-700 dark:o1-text-gray-200 o1-whitespace-nowrap o1-overflow-hidden o1-text-ellipsis"
            :class="{ 'o1-opacity-50': !item.enabled }"
          >
            {{ item.name }}
          </div>

          <div
            class="o1-ml-2 o1-text-xs o1-text-gray-500 dark:o1-text-gray-400 o1-whitespace-nowrap o1-text-ellipsis o1-overflow-hidden"
            :class="{ 'o1-opacity-50': !item.enabled }"
          >
            {{ item.displayValue }}
          </div>

          <span
            v-if="getOwnContentLocales(item).length"
            class="menu-item-badge is-own-content"
            :class="{ 'is-active': getOwnContentLocales(item).includes(activeLocale) }"
            :title="getOwnContentTitle(item)"
            :aria-label="getOwnContentTitle(item)"
            role="img"
          >
            <Icon name="adjustments-horizontal" type="micro" />
            {{ getOwnContentLocales(item).join(' ') }}
          </span>
        </div>

        <div
          v-if="usedLocales.length > 1 && !isInAllLocales(item)"
          class="menu-item-locales o1-flex o1-items-center o1-shrink-0 o1-ml-auto o1-pl-2 o1-text-gray-500 dark:o1-text-gray-400"
        >
          <span
            v-for="locale in getLocales(item)"
            :key="locale"
            class="menu-item-badge is-locale"
            :class="{ 'is-active': locale === activeLocale, 'is-hidden': !item.visibleLocales.includes(locale) }"
            :title="getLocaleTitle(item, locale)"
          >
            {{ locale }}
          </span>
        </div>

        <div v-if="!readonly" class="buttons o1-flex o1-shrink-0 o1-ml-2" @mousedown.stop @dragstart.prevent>
          <button
            v-for="action in getActions(item)"
            :key="action.event"
            type="button"
            class="menu-item-button"
            :class="{ 'is-danger': action.danger }"
            :title="action.label"
            :aria-label="action.label"
            @click.prevent="$emit(action.event, item)"
          >
            <Icon :name="action.icon" type="micro" />
          </button>
        </div>
      </component>
    </template>
  </vue-nestable>
</template>

<script>
import { hasOwnContent } from '../tree';
import { VueNestable, VueNestableHandle } from 'vue3-nestable';
import { Icon } from 'laravel-nova-ui';

export default {
  props: {
    value: {
      type: Array,
      required: true,
    },
    maxDepth: {
      type: Number,
      required: false,
      default: 10,
    },
    readonly: {
      type: Boolean,
      default: false,
    },
    activeLocale: {
      type: String,
    },
    locales: {
      type: Object,
      default: () => ({}),
    },
    usedLocales: {
      type: Array,
      default: () => [],
    },
  },

  components: {
    VueNestable,
    VueNestableHandle,
    Icon,
  },

  data: () => ({
    duplicateItem: null,
  }),

  computed: {
    statusLabels() {
      return {
        new: this.__('novaMenuBuilder.pendingNew'),
        edited: this.__('novaMenuBuilder.pendingEdited'),
        deleted: this.__('novaMenuBuilder.pendingDeleted'),
      };
    },
  },

  methods: {
    getActions({ status, canBeRestored }) {
      if (canBeRestored) {
        return [{ event: 'restoreItem', icon: 'arrow-uturn-left', label: this.__('novaMenuBuilder.restore') }];
      }

      if (status === 'deleted') return [];

      return [
        { event: 'editMenu', icon: 'pencil-square', label: this.__('novaMenuBuilder.edit') },
        { event: 'duplicateMenuItem', icon: 'square-2-stack', label: this.__('novaMenuBuilder.duplicate') },
        { event: 'removeMenu', icon: 'trash', label: this.__('novaMenuBuilder.delete'), danger: true },
      ];
    },

    isInAllLocales(item) {
      return this.usedLocales.every(locale => item.visibleLocales.includes(locale));
    },

    // Not if it's only in one locale, as there's nothing to be separate from
    getOwnContentLocales(item) {
      return item.locales.length > 1 ? this.getLocales(item).filter(locale => hasOwnContent(item, locale)) : [];
    },

    getOwnContentTitle(item) {
      const names = this.getOwnContentLocales(item).map(locale => this.locales[locale]);

      return this.__('novaMenuBuilder.ownContent', { locale: names.join(', ') });
    },

    getLocaleTitle({ visibleLocales }, locale) {
      const name = this.locales[locale];

      return visibleLocales.includes(locale) ? name : this.__('novaMenuBuilder.hiddenInLocales', { locales: name });
    },

    // In the same order as everywhere else
    getLocales(item) {
      return Object.keys(this.locales).filter(locale => item.locales.includes(locale));
    },

    hasChildren(item) {
      return Array.isArray(item.children) && item.children.length;
    },

    toggleMenuChildrenCascade(item) {
      if (item.classProp.find(className => className === 'hide-cascade')) {
        item.classProp.splice(item.classProp.indexOf('hide-cascade'), 1);
      } else {
        item.classProp.push('hide-cascade');
      }
      this.$emit('saveMenuLocalState', item);
    },

    isCascadeOpen(item) {
      return !item.classProp.find(className => className === 'hide-cascade');
    },

    beforeMove({ dragItem, pathFrom, pathTo }) {
      // Includes sub-items that are hidden in this locale
      if (pathTo.length + dragItem.depth - 1 > this.maxDepth) return false;

      if (dragItem.nestable) {
        return true;
      }

      return pathTo.length === 1;
    },
  },
};
</script>

<style lang="scss">
.menu-builder {
  .v-popover,
  .v-popover > * > span {
    display: flex;
    justify-content: center;
    align-items: center;
  }
}
.justify-end {
  justify-content: flex-end;
}

.menu-item-button {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  border-radius: 4px;
  color: rgba(var(--colors-gray-500));

  .dark & {
    color: rgba(var(--colors-gray-400));
  }
}

.menu-item-badge {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 18px;
  margin-left: 4px;

  &.is-own-content {
    flex-shrink: 0;
    gap: 3px;
    margin-left: 8px;

    svg {
      width: 12px;
      height: 12px;
    }
  }

  &.is-locale,
  &.is-own-content {
    padding: 0 4px;
    border-radius: 4px;
    background-color: rgba(var(--colors-gray-100));
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;

    .dark & {
      background-color: rgba(var(--colors-gray-900));
    }

    &.is-active,
    .dark &.is-active {
      background-color: rgba(var(--colors-primary-500), 0.15);
      color: rgba(var(--colors-primary-500));
    }

    &.is-hidden {
      opacity: 0.5;
      text-decoration: line-through;
    }
  }
}

button.menu-item-button {
  &:hover,
  &:focus-visible,
  .dark &:hover,
  .dark &:focus-visible {
    outline: none;
    background-color: rgba(var(--colors-primary-500), 0.15);
    color: rgba(var(--colors-primary-500));
  }

  &.is-danger:hover,
  &.is-danger:focus-visible,
  .dark &.is-danger:hover,
  .dark &.is-danger:focus-visible {
    background-color: rgba(var(--colors-red-500), 0.15);
    color: rgba(var(--colors-red-500));
  }
}
</style>
