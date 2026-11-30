<template>
  <DefaultField :field="field" :errors="errors" :show-help-text="showHelpText" :full-width-content="fullWidthContent">
    <template #field>
      <div class="o1-text-gray-700 dark:o1-text-gray-200" v-html="field.value" />
    </template>
  </DefaultField>
</template>

<script>
import { FormField, HandlesValidationErrors } from 'laravel-nova';

// Displays a value on forms, that can't be changed
export default {
  mixins: [FormField, HandlesValidationErrors],

  methods: {
    fill() {},
  },
};
</script>
