<template>
  <Modal :show="showModal" class="bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden">
    <ModalHeader v-text="__('novaMenuBuilder.copyMenuItemsFromTitle')" />

    <form @submit.prevent="copyMenuItems" autocomplete="off">
      <DefaultField
        :field="{
          fullWidth: true,
          stacked: true,
          withLabel: true,
          visible: true,
          name: __('novaMenuBuilder.menuResourceSingularLabel'),
        }"
      >
        <template #field>
          <select v-model="selectedMenu" class="w-full form-control form-input form-control-bordered">
            <option v-for="menu in menuOptions" :key="menu.id" :value="menu.id">
              {{ menu.name }}
            </option>
          </select>
        </template>
      </DefaultField>
    </form>

    <ModalFooter class="flex justify-end">
      <div class="ml-auto">
        <Button variant="link" state="mellow" :label="__('Cancel')" @click.prevent="$emit('closeModal')" class="mr-3" />

        <Button
          type="button"
          dusk="confirm-action-button"
          state="default"
          variant="solid"
          :label="__('novaMenuBuilder.copyMenuItemsButtonTitle')"
          @click.prevent="copyMenuItems"
        />
      </div>
    </ModalFooter>
  </Modal>
</template>

<script>
import api from '../../api';
import { Button } from 'laravel-nova-ui';

export default {
  props: ['showModal', 'resourceId'],

  data: () => ({
    menuOptions: [],
    selectedMenu: void 0,
  }),

  components: { Button },

  async mounted() {
    const { data } = await api.getMenus({ notEmpty: true });

    this.menuOptions = data.filter(menu => String(menu.id) !== String(this.resourceId));
    this.selectedMenu = this.menuOptions[0] ? this.menuOptions[0].id : void 0;
  },

  methods: {
    copyMenuItems() {
      if (!this.selectedMenu) return;
      this.$emit('copyItems', this.selectedMenu);
      this.$emit('closeModal');
    },
  },
};
</script>
