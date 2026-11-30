import MenuBuilderField from './components/MenuBuilderField';
import MenuEditorPanel from './components/MenuEditorPanel';
import MenuBuilderTextField from './components/MenuBuilderTextField';

Nova.booting((Vue, router) => {
  Nova.inertia('NovaMenu', require('./views/MenuIndexView').default);

  Vue.component('menu-builder', require('./components/MenuBuilder').default);
  Vue.component('form-menu-editor-panel', MenuEditorPanel);
  Vue.component('form-menu-builder-field', MenuBuilderField);
  Vue.component('form-menu-builder-text-field', MenuBuilderTextField);
  Vue.component('detail-menu-builder-field', {
    extends: MenuBuilderField,
    computed: { readonly: () => true },
  });
});
