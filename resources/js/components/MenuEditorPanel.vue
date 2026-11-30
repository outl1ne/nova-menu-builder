<template>
  <div class="menu-editor" :dusk="`${panel.attribute}-panel`">
    <Heading :level="1" class="mb-3">{{ panel.name }}</Heading>

    <div class="menu-editor-box bg-white dark:bg-gray-800 rounded-lg shadow">
      <div v-for="(fields, column) in columns" :key="column" :class="`menu-editor-${column}`">
        <component
          v-for="(field, index) in fields"
          :key="index"
          :index="index"
          :is="`form-${field.component}`"
          :errors="validationErrors"
          :resource-id="resourceId"
          :resource-name="resourceName"
          :related-resource-name="relatedResourceName"
          :related-resource-id="relatedResourceId"
          :field="field"
          :via-resource="viaResource"
          :via-resource-id="viaResourceId"
          :via-relationship="viaRelationship"
          :shown-via-new-relation-modal="shownViaNewRelationModal"
          :form-unique-id="formUniqueId"
          :mode="mode"
          :show-help-text="showHelpText"
          @field-changed="$emit('field-changed')"
          @file-deleted="$emit('update-last-retrieved-at-timestamp')"
          @file-upload-started="$emit('file-upload-started')"
          @file-upload-finished="$emit('file-upload-finished')"
        />
      </div>
    </div>
  </div>
</template>

<script>
import { mapProps } from 'laravel-nova';

// Replaces Nova's own panel on the update view, so it has the same props and events
export default {
  emits: [
    'field-changed',
    'update-last-retrieved-at-timestamp',
    'file-deleted',
    'file-upload-started',
    'file-upload-finished',
  ],

  props: {
    ...mapProps(['mode']),
    shownViaNewRelationModal: { type: Boolean, default: false },
    showHelpText: { type: Boolean, default: false },
    panel: { type: Object, required: true },
    name: { default: 'Panel' },
    fields: { type: Array, default: [] },
    formUniqueId: { type: String },
    validationErrors: { type: Object, required: true },
    resourceName: { type: String, required: true },
    resourceId: { type: [Number, String] },
    relatedResourceName: { type: String },
    relatedResourceId: { type: [Number, String] },
    viaResource: { type: String },
    viaResourceId: { type: [Number, String] },
    viaRelationship: { type: String },
  },

  computed: {
    columns() {
      const isMenuBuilder = field => field.component === 'menu-builder-field';

      return {
        settings: this.panel.fields.filter(field => !isMenuBuilder(field)),
        items: this.panel.fields.filter(isMenuBuilder),
      };
    },
  },
};
</script>

<style lang="scss">
$editor-width: 1120px;

.menu-editor {
  max-width: $editor-width;
  margin-left: auto;
  margin-right: auto;

  #menu-builder-field {
    max-width: none;
  }
}

// Must not hide its overflow, as that would disable the sticky settings
.menu-editor-settings {
  padding: 8px 0;

  > * {
    padding-top: 12px;
    padding-bottom: 12px;
  }
}

.menu-editor-items {
  min-width: 0;
  border-top: 1px solid rgba(var(--colors-gray-100));

  .dark & {
    border-color: rgba(var(--colors-gray-700));
  }
}

// Not a container query, because containers can also contain position: fixed, which is used when dragging
@media (min-width: 1280px) {
  .menu-editor-box {
    display: grid;
    grid-template-columns: 320px minmax(0, 1fr);
  }

  .menu-editor-settings {
    position: sticky;
    top: 16px;
    align-self: start;
    // Dropdowns must be above the menu items
    z-index: 1;
  }

  .menu-editor-items {
    border-top: none;
    border-left: 1px solid rgba(var(--colors-gray-100));
  }
}

// Nova's own buttons
form:has(.menu-editor) > div:last-child {
  max-width: $editor-width;
  margin-left: auto;
  margin-right: auto;

  // Has to be more specific than the spacing between the buttons
  > .help-text.menu-builder-unsaved-changes {
    order: -1;
    margin-left: 0;
    padding: 0;
  }

  @media (min-width: 768px) {
    position: sticky;
    bottom: 0;
    z-index: 10;
    padding: 12px;
    border-top: 1px solid rgba(var(--colors-gray-200));
    background-color: rgba(var(--colors-gray-100));

    .dark & {
      border-color: rgba(var(--colors-gray-700));
      background-color: rgba(var(--colors-gray-900));
    }

    > button {
      flex-shrink: 0;
    }

    > .help-text.menu-builder-unsaved-changes {
      margin-right: auto;
    }
  }
}
</style>
