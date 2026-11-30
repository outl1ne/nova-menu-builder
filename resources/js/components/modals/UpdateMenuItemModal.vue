<template>
  <Modal
    :show="showModal"
    class="bg-white dark:bg-gray-800 rounded-lg shadow-lg"
    align="flex justify-end"
    @close-via-escape="$emit('close-modal')"
  >
    <ModalHeader>
      {{ __(update ? 'novaMenuBuilder.updateModalTitle' : 'novaMenuBuilder.createModalTitle') }}
    </ModalHeader>

    <div class="o1-pt-2 o1-pb-6">
      <form @submit.prevent="storeWithData(update ? 'updateItem' : 'confirmItemCreate')" autocomplete="off">
        <!-- Shared between locales -->
        <DefaultField
          v-if="Object.keys(locales).length > 1"
          :errors="wrappedErrors"
          :fullWidthContent="true"
          :field="{
            ...defaultFieldProps,
            validationKey: 'locales',
            name: __('novaMenuBuilder.locales'),
          }"
        >
          <template #field>
            <div
              class="o1-flex o1-flex-wrap o1-gap-x-6 o1-gap-y-2"
              role="group"
              :aria-label="__('novaMenuBuilder.locales')"
            >
              <toggle-switch
                v-for="(name, locale) in locales"
                :key="locale"
                :name="`locale-${locale}`"
                :label="name"
                :model-value="newItem.locales.includes(locale)"
                @update:model-value="toggleLocale(locale)"
              />
            </div>

            <HelpText v-if="hiddenLocales.length" class="o1-mt-2" dusk="hidden-in-locales">
              {{ __('novaMenuBuilder.hiddenInLocales', { locales: getLocaleNames(hiddenLocales) }) }}
            </HelpText>
          </template>
        </DefaultField>

        <DefaultField
          :errors="wrappedErrors"
          :fullWidthContent="true"
          :field="{
            ...defaultFieldProps,
            validationKey: 'class',
            name: __('novaMenuBuilder.menuItemType'),
          }"
        >
          <template #field>
            <select
              :value="linkType.class"
              @change="e => $emit('onLinkTypeUpdate', e.target.value)"
              class="w-full form-control form-input form-control-bordered"
            >
              <option value="" disabled>{{ __('novaMenuBuilder.chooseMenuItemType') }}</option>
              <option v-for="menuType in menuItemTypes" :key="menuType.class" :value="menuType.class">
                {{ __(menuType.name) }}
              </option>
            </select>

            <HelpText v-if="isShared && isTypeChanged" class="o1-mt-2" dusk="type-changed-help">
              {{ __('novaMenuBuilder.typeChangedHelp') }}
            </HelpText>
          </template>
        </DefaultField>

        <div class="px-6 md:px-8 @md/modal:px-8 o1-flex o1-flex-wrap o1-gap-x-6 o1-gap-y-2 o1-pt-1 o1-pb-6">
          <toggle-switch v-model="newItem.enabled" name="enabled" :label="__('novaMenuBuilder.menuItemActive')" />

          <toggle-switch
            v-if="maxDepth !== 1"
            v-model="newItem.nestable"
            name="nestable"
            :label="__('novaMenuBuilder.nestableLabel')"
          />

          <toggle-switch
            v-if="linkType.type && linkType.type !== 'text'"
            name="target"
            :label="__('novaMenuBuilder.openInNewTab')"
            :model-value="newItem.target === '_blank'"
            @update:model-value="newItem.target = $event ? '_blank' : '_self'"
          />
        </div>

        <!-- Always kept per locale -->
        <section :aria-label="nameTitle">
          <div :class="sectionHeaderClass">
            <Heading :level="3">{{ nameTitle }}</Heading>
          </div>

          <div class="o1-py-5">
            <DefaultField
              :errors="wrappedErrors"
              :fullWidthContent="true"
              :field="{
                ...defaultFieldProps,
                withLabel: false,
                validationKey: 'name',
              }"
            >
              <template #field>
                <input
                  :placeholder="__('novaMenuBuilder.menuItemName')"
                  :aria-label="nameTitle"
                  :class="{ 'o1-border-red-400': getError('name') }"
                  class="w-full form-control form-input form-control-bordered"
                  id="name"
                  type="text"
                  v-model="newItem.name"
                />
              </template>
            </DefaultField>
          </div>
        </section>

        <!-- Shared between locales, unless they have their own -->
        <section v-if="hasContent" :aria-label="contentTitle">
          <div :class="sectionHeaderClass">
            <Heading :level="3">{{ contentTitle }}</Heading>

            <toggle-switch
              v-if="isShared"
              name="own-content"
              :label="__('novaMenuBuilder.ownContent', { locale: locales[activeLocale] })"
              :disabled="isTypeChanged || isMenuItemUpdating"
              :model-value="newItem.ownContent"
              @update:model-value="$emit('setOwnContent', $event)"
            />

            <HelpText v-if="contentHelp" class="o1-w-full" dusk="content-help">{{ contentHelp }}</HelpText>
          </div>

          <DefaultField
            v-if="linkType.type === 'static-url'"
            :errors="wrappedErrors"
            :fullWidthContent="true"
            :field="{
              ...defaultFieldProps,
              validationKey: 'value',
              name: __('novaMenuBuilder.menuItemUrlFieldName'),
            }"
          >
            <template #field>
              <input
                :placeholder="__('novaMenuBuilder.menuItemUrlFieldName')"
                :class="{ 'o1-border-red-400': getError('value') }"
                class="w-full form-control form-input form-control-bordered"
                id="url"
                type="text"
                v-model="newItem.value"
              />
            </template>
          </DefaultField>

          <DefaultField
            v-if="linkType.type === 'select'"
            class="option-select-field o1-menu-builder-multiselect-wrapper"
            :errors="wrappedErrors"
            :fullWidthContent="true"
            :field="{
              ...defaultFieldProps,
              validationKey: 'value',
              name: __('novaMenuBuilder.menuItemValue'),
            }"
          >
            <template #field>
              <multiselect
                ref="multiselect"
                :options="options"
                :placeholder="__('novaMenuBuilder.chooseOption')"
                :value="selectedOption"
                @input="handleChange"
                @close="handleClose"
                @remove="handleRemove"
                @open="handleOpen"
                label="label"
                track-by="id"
                selectLabel=""
                selectGroupLabel=""
                selectedLabel=""
                deselectLabel=""
                deselectGroupLabel=""
              >
                <template #singleLabel>
                  <span>{{ selectedOption ? selectedOption.label : '' }}</span>
                </template>

                <template #noOptions>
                  <span>No options</span>
                </template>

                <template #noResult>
                  <span>No results</span>
                </template>
              </multiselect>
            </template>
          </DefaultField>

          <template v-if="fields && fields.length">
            <component
              v-for="(field, i) in fields"
              :is="`form-${field.component}`"
              :key="`${linkType.class}_${newItem.contentVersion}_${i}`"
              :field="field"
              :resource-id="resourceId"
              :resource-name="resourceName"
              :errors="wrappedErrors"
              :show-errors="true"
              class="menu-item-component"
              :fullWidthContent="true"
            />
          </template>
        </section>
      </form>
    </div>

    <ModalFooter class="flex justify-end">
      <div class="ml-auto">
        <Button variant="link" state="mellow" :label="__('Cancel')" @click.prevent="$emit('closeModal')" class="mr-3" />

        <Button
          type="button"
          dusk="confirm-action-button"
          state="default"
          variant="solid"
          :disabled="isMenuItemUpdating"
          :loading="isMenuItemUpdating"
          :label="__(update ? 'novaMenuBuilder.updatebuttonTitle' : 'novaMenuBuilder.createButtonTitle')"
          @click.prevent="storeWithData(update ? 'updateItem' : 'confirmItemCreate')"
        />
      </div>
    </ModalFooter>
  </Modal>
</template>

<script>
import { hasOwnContent } from '../../tree';
import { HandlesValidationErrors } from 'laravel-nova';
import { Errors } from 'laravel-nova';
import { Button } from 'laravel-nova-ui';
import Multiselect from 'vue-multiselect/src/Multiselect';
import ToggleSwitch from '../core/ToggleSwitch';

export default {
  mixins: [HandlesValidationErrors],

  props: [
    'newItem',
    'showModal',
    'update',
    'linkType',
    'menuItemTypes',
    'resourceName',
    'resourceId',
    'isMenuItemUpdating',
    'maxDepth',
    'locales',
    'activeLocale',
  ],

  data: () => ({
    defaultFieldProps: {
      fullWidth: true,
      stacked: true,
      withLabel: true,
      visible: true,
    },
    overflowHiddenParent: null,
    sectionHeaderClass:
      'px-6 md:px-8 @md/modal:px-8 o1-flex o1-flex-wrap o1-items-center o1-justify-between o1-gap-x-4 o1-gap-y-2 o1-py-4 o1-border-t o1-border-b o1-border-gray-100 o1-bg-gray-50 dark:o1-border-gray-700 dark:o1-bg-gray-900',
  }),

  components: { Button, Multiselect, ToggleSwitch },

  watch: {
    'newItem.name'(newName) {
      this.emitFieldValueChange('name', newName);
    },

    showModal(show) {
      this.$nextTick(() => {
        const scrollWrap = document.querySelector('.modal.fixed');
        if (scrollWrap) {
          if (show) scrollWrap.addEventListener('scroll', this.repositionDropdown);
          else scrollWrap.removeEventListener('scroll', this.repositionDropdown);
        }
      });
    },
  },

  mounted() {
    this.$nextTick(() => {
      if (!this.overflowHiddenParent && this.$refs.multiselect && this.$refs.multiselect.$el) {
        let parent = this.$refs.multiselect.$el.parentElement;
        let parentWithOverflowHidden = null;
        while (parent && !parentWithOverflowHidden) {
          if (parent.classList.contains('overflow-hidden')) parentWithOverflowHidden = parent;
          parent = parent.parentElement;
        }
        this.overflowHiddenParent = parentWithOverflowHidden;
      }

      if (this.overflowHiddenParent) this.overflowHiddenParent.style.overflow = 'visible';
    });
  },

  computed: {
    isShared() {
      return this.update && (this.newItem.originalLocales || []).length > 1;
    },

    isTypeChanged() {
      return this.linkType.class !== this.newItem.class;
    },

    // The parent isn't in these locales, so the item isn't displayed there either
    hiddenLocales() {
      const { locales, parentLocales } = this.newItem;

      return Object.keys(this.locales).filter(
        locale => parentLocales && locales.includes(locale) && !parentLocales.includes(locale)
      );
    },

    // Types without a value and custom fields have nothing else to fill in
    hasContent() {
      return ['static-url', 'select'].includes(this.linkType.type) || this.fields.length > 0;
    },

    nameTitle() {
      return this.getTitle('novaMenuBuilder.menuItemName', this.isShared);
    },

    contentTitle() {
      return this.getTitle('novaMenuBuilder.content', this.isShared && this.newItem.ownContent);
    },

    contentHelp() {
      if (!this.isShared || this.isTypeChanged || this.newItem.ownContent) return null;

      const others = Object.keys(this.locales).filter(
        locale =>
          locale !== this.activeLocale && this.newItem.locales.includes(locale) && !hasOwnContent(this.newItem, locale)
      );

      return others.length ? this.__('novaMenuBuilder.sharedContent', { locales: this.getLocaleNames(others) }) : null;
    },

    options() {
      const options = [...this.linkType.options];
      options.unshift({ id: '', label: this.__('novaMenuBuilder.chooseOption') });
      return options;
    },

    fields() {
      let fields = this.linkType.fields || [];

      if (this.update) {
        fields = (this.linkType.class === this.newItem.class ? this.newItem.fields : this.linkType.fields) || [];
        fields.forEach(f => {
          if (f.component === 'slug-field') {
            f.updating = true;
            f.readonly = true;
            f.showCustomizeButton = true;
          }
        });
      }

      fields.forEach(f => {
        f.stacked = true;
        f.fullWidth = true;
        f.withLabel = true;
      });

      return fields || [];
    },

    wrappedErrors() {
      const ogErrors = this.$props.errors;
      if (ogErrors && typeof ogErrors.has === 'function') return ogErrors;
      let newerror = new Errors(ogErrors || {});
      return newerror;
    },

    selectedOption() {
      if (this.linkType.type === 'select') {
        return this.options.find(option => option.id === this.newItem.value);
      }
      return void 0;
    },
  },

  methods: {
    getTitle(key, isOnlyThisLocale) {
      return isOnlyThisLocale ? `${this.__(key)} (${this.locales[this.activeLocale]})` : this.__(key);
    },

    getLocaleNames(locales) {
      return locales.map(locale => this.locales[locale]).join(', ');
    },

    toggleLocale(locale) {
      const selected = this.newItem.locales;

      this.newItem.locales = Object.keys(this.locales).filter(key => selected.includes(key) !== (key === locale));
    },

    handleChange(value) {
      this.$emit('onLinkModelUpdate', value ? value.id : void 0);
      this.$nextTick(this.repositionDropdown);
    },

    handleOpen() {
      this.$nextTick(this.repositionDropdown);
    },

    handleClose() {
      if (this.overflowHiddenParent) this.overflowHiddenParent.style.overflow = null;
    },

    handleRemove() {
      this.$nextTick(this.repositionDropdown);
    },

    storeWithData(eventType) {
      this.fields.forEach(field => {
        const formData = new FormData();
        field.fill(formData);

        const values = Array.from(formData.values());

        if (field.component === 'trix-field') {
          this.newItem[field.attribute] = values[0];
          return;
        }

        // Is array
        const firstKey = Array.from(formData.keys())[0];
        if (firstKey && firstKey.endsWith(']')) {
          this.newItem[field.attribute] = values || [];
        } else {
          if (values.length === 0) this.newItem[field.attribute] = void 0;
          if (values.length === 1) this.newItem[field.attribute] = values[0];
          if (values.length > 1) this.newItem[field.attribute] = values;
        }
      });

      this.$emit(eventType);
    },

    repositionDropdown(onOpen = false) {
      const ms = this.$refs.multiselect;
      if (!ms) return;

      const el = ms.$el;

      const handlePositioning = () => {
        if (onOpen) ms.$refs.list.scrollTop = 0;

        const { height } = el.getBoundingClientRect();

        const top = height;

        ms.$refs.list.style.position = 'absolute';
        ms.$refs.list.style.width = `${el.clientWidth + 1}px`;
        ms.$refs.list.style.top = `${top}px`;
        ms.$refs.list.style['border-radius'] = '0 0 5px 5px';
      };

      if (onOpen) this.$nextTick(handlePositioning);
      else handlePositioning();
    },

    getError(key) {
      return this.wrappedErrors.has(key);
    },

    emitFieldValue(attribute, value) {
      Nova.$emit(`${attribute}-value`, value);
    },

    emitFieldValueChange(attribute, value) {
      Nova.$emit(`${attribute}-change`, value);
    },
  },
};
</script>

<style lang="scss">
/* Makes vue-multiselect look like Nova's .form-input.form-control-bordered */
.o1-menu-builder-multiselect-wrapper {
  .multiselect {
    min-height: 36px;
    color: rgba(var(--colors-gray-600));

    .dark & {
      color: rgba(var(--colors-gray-400));
    }
  }

  .multiselect__tags {
    min-height: 36px;
    padding: 8px 40px 8px 12px;
    border: none;
    border-radius: 4px;
    background-color: #fff;
    box-shadow: 0 0 0 1px rgba(var(--colors-gray-950), 0.1), 0 1px 3px 0 rgba(0, 0, 0, 0.1),
      0 1px 2px -1px rgba(0, 0, 0, 0.1);

    .dark & {
      background-color: rgba(var(--colors-gray-900));
      box-shadow: 0 0 0 1px rgba(var(--colors-gray-100), 0.1), 0 1px 3px 0 rgba(0, 0, 0, 0.1),
        0 1px 2px -1px rgba(0, 0, 0, 0.1);
    }
  }

  .multiselect--active .multiselect__tags,
  .dark & .multiselect--active .multiselect__tags {
    box-shadow: 0 0 0 2px rgba(var(--colors-primary-500));
  }

  .multiselect__single,
  .multiselect__input,
  .multiselect__placeholder {
    min-height: 20px;
    margin: 0;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
    color: inherit;
    font-size: 14px;
    line-height: 20px;
  }

  .multiselect__single {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .multiselect__placeholder,
  .multiselect__input::placeholder {
    color: rgba(var(--colors-gray-400));

    .dark & {
      color: rgba(var(--colors-gray-600));
    }
  }

  .multiselect__select {
    height: 36px;

    &::before {
      border-color: rgba(var(--colors-gray-400)) transparent transparent;
    }
  }

  .multiselect__content-wrapper {
    border-color: rgba(var(--colors-gray-200));
    background-color: #fff;
    transition: none;

    .dark & {
      border-color: rgba(var(--colors-gray-700));
      background-color: rgba(var(--colors-gray-900));
    }
  }

  .multiselect__content {
    overflow: hidden;
    width: 100%;
  }

  .multiselect__option {
    min-height: 32px;
    padding: 8px 12px;
    font-size: 14px;

    &::after {
      display: none;
    }
  }

  .multiselect__option--selected {
    background-color: transparent;
    color: rgba(var(--colors-primary-500));
  }

  .multiselect__option--highlight {
    background-color: rgba(var(--colors-primary-500));
    color: #fff;

    .dark & {
      color: rgba(var(--colors-gray-900));
    }

    /* Choosing the selected option again clears it */
    &.multiselect__option--selected {
      background-color: rgba(var(--colors-red-400));
    }
  }
}
</style>
