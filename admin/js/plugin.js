/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineAsyncComponent } from 'vue'
import {
  VAlert,
  VAutocomplete,
  VAvatar,
  VBtn,
  VCard,
  VCardActions,
  VCardText,
  VCardTitle,
  VCheckbox,
  VCheckboxBtn,
  VChip,
  VCol,
  VCombobox,
  VContainer,
  VDataTable,
  VDialog,
  VDivider,
  VFileInput,
  VForm,
  VIcon,
  VImg,
  VList,
  VListGroup,
  VListItem,
  VListItemTitle,
  VListSubheader,
  VMenu,
  VPagination,
  VProgressCircular,
  VProgressLinear,
  VRadio,
  VRadioGroup,
  VRow,
  VSelect,
  VSheet,
  VSpacer,
  VSwitch,
  VTab,
  VTable,
  VTabs,
  VTabsWindow,
  VTabsWindowItem,
  VTextField,
  VTextarea,
  VToolbar,
  VToolbarTitle,
  VWindow,
  VWindowItem
} from 'vuetify/components'

/**
 * Stable host-owned Vuetify surface for external admin panels.
 *
 * Keep this to common form, layout, list, feedback and navigation primitives.
 * Host-shell components, Labs components and heavy specialized widgets stay
 * private until an extension has a concrete need for them.
 */
export const pluginComponents = Object.freeze({
  VAlert,
  VAutocomplete,
  VAvatar,
  VBtn,
  VCard,
  VCardActions,
  VCardText,
  VCardTitle,
  VCheckbox,
  VCheckboxBtn,
  VChip,
  VCol,
  VCombobox,
  VContainer,
  VDataTable,
  VDialog,
  VDivider,
  VFileInput,
  VForm,
  VIcon,
  VImg,
  VList,
  VListGroup,
  VListItem,
  VListItemTitle,
  VListSubheader,
  VMenu,
  VPagination,
  VProgressCircular,
  VProgressLinear,
  VRadio,
  VRadioGroup,
  VRow,
  VSelect,
  VSheet,
  VSpacer,
  VSwitch,
  VTab,
  VTable,
  VTabs,
  VTabsWindow,
  VTabsWindowItem,
  VTextField,
  VTextarea,
  VToolbar,
  VToolbarTitle,
  VWindow,
  VWindowItem,
  CmsActionMenu: defineAsyncComponent(() => import('./components/ActionMenu.vue')),
  CmsDialog: defineAsyncComponent(() => import('./components/Dialog.vue')),
  CmsFilePicker: defineAsyncComponent(() => import('./components/FileDialog.vue')),
  CmsLoadingSpinner: defineAsyncComponent(() => import('./components/LoadingSpinner.vue')),
  CmsMarkdown: defineAsyncComponent(() => import('./components/Markdown.vue'))
})

/**
 * Registers the host-owned UI surface globally, so external plugin components and all their children can use it
 */
export default {
  install(app) {
    for (const [name, component] of Object.entries(pluginComponents)) {
      app.component(name, component)
    }
  }
}
