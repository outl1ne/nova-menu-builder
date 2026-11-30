<template>
  <label class="menu-builder-toggle" :class="{ 'is-disabled': disabled }">
    <input
      v-bind="$attrs"
      type="checkbox"
      role="switch"
      :checked="modelValue"
      :disabled="disabled"
      @change="$emit('update:modelValue', $event.target.checked)"
    />
    <span>{{ label }}</span>
  </label>
</template>

<script>
export default {
  inheritAttrs: false,

  emits: ['update:modelValue'],

  props: {
    modelValue: Boolean,
    disabled: Boolean,
    label: String,
  },
};
</script>

<style lang="scss">
.menu-builder-toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  user-select: none;

  &.is-disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  input {
    appearance: none;
    position: relative;
    flex-shrink: 0;
    width: 32px;
    height: 18px;
    margin: 0;
    border-radius: 9px;
    background-color: rgba(var(--colors-gray-300));
    cursor: inherit;
    transition: background-color 0.15s;

    .dark & {
      background-color: rgba(var(--colors-gray-600));
    }

    &::before {
      content: '';
      position: absolute;
      top: 2px;
      inset-inline-start: 2px;
      width: 14px;
      height: 14px;
      border-radius: 50%;
      background-color: #fff;
      box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
      transition: inset-inline-start 0.15s;
    }

    &:checked,
    .dark &:checked {
      background-color: rgba(var(--colors-primary-500));
    }

    &:checked::before {
      inset-inline-start: 16px;
    }

    &:focus-visible {
      outline: 2px solid rgba(var(--colors-primary-500));
      outline-offset: 2px;
    }
  }
}
</style>
