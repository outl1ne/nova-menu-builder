<template>
  <Modal :show="showModal" class="bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden">
    <ModalHeader v-text="__('novaMenuBuilder.delConfirmModalTitle')" />

    <div class="p-6 grid gap-6">
      <p v-if="itemToDelete && itemToDelete.children.length > 0">
        {{ __('novaMenuBuilder.delConfirmModalDescChildren') }}
      </p>
      <p v-if="itemToDelete && itemToDelete.locales.length > 1">
        {{ __('novaMenuBuilder.delConfirmModalDescLocales', { locales: localeNames }) }}
      </p>
      <p>
        {{ __('novaMenuBuilder.delConfirmModalDesc') }}
      </p>
    </div>

    <ModalFooter class="flex justify-end">
      <div class="ml-auto">
        <Button variant="link" state="mellow" :label="__('Cancel')" @click.prevent="$emit('closeModal')" class="mr-3" />

        <Button
          type="button"
          dusk="confirm-action-button"
          state="danger"
          :label="__('novaMenuBuilder.delConfirmModalConfirm')"
          @click.prevent="$emit('confirmItemDelete')"
        />
      </div>
    </ModalFooter>
  </Modal>
</template>

<script>
import { Button } from 'laravel-nova-ui';

export default {
  props: ['showModal', 'itemToDelete', 'locales'],
  components: { Button },

  computed: {
    localeNames() {
      return this.itemToDelete.locales.map(locale => this.locales[locale] || locale).join(', ');
    },
  },
};
</script>
