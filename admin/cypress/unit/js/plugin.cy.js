import pluginUi, { pluginComponents } from '../../../js/plugin'
import { pluginComponent } from '../../../js/stores/plugin'

describe('pluginComponents', () => {
  const common = [
    'VAlert',
    'VAutocomplete',
    'VAvatar',
    'VBtn',
    'VCard',
    'VCardActions',
    'VCardText',
    'VCardTitle',
    'VCheckbox',
    'VCheckboxBtn',
    'VChip',
    'VCol',
    'VCombobox',
    'VContainer',
    'VDataTable',
    'VDialog',
    'VDivider',
    'VFileInput',
    'VForm',
    'VIcon',
    'VImg',
    'VList',
    'VListGroup',
    'VListItem',
    'VListItemTitle',
    'VListSubheader',
    'VMenu',
    'VPagination',
    'VProgressCircular',
    'VProgressLinear',
    'VRadio',
    'VRadioGroup',
    'VRow',
    'VSelect',
    'VSheet',
    'VSpacer',
    'VSwitch',
    'VTab',
    'VTable',
    'VTabs',
    'VTabsWindow',
    'VTabsWindowItem',
    'VTextField',
    'VTextarea',
    'VToolbar',
    'VToolbarTitle',
    'VWindow',
    'VWindowItem',
    'CmsActionMenu',
    'CmsDialog',
    'CmsFilePicker',
    'CmsLoadingSpinner',
    'CmsMarkdown'
  ]

  it('registers the common component contract globally', () => {
    const registered = {}
    pluginUi.install({ component: (name, component) => (registered[name] = component) })

    expect(Object.keys(pluginComponents)).to.deep.equal(common)
    expect(registered).to.deep.equal({ ...pluginComponents })
  })

  it('keeps shell, Labs and heavy specialized components private', () => {
    expect(Object.keys(pluginComponents)).not.to.include.members([
      'VApp',
      'VAppBar',
      'VColorInput',
      'VDataTable',
      'VDateInput',
      'VDatePicker',
      'VLayout',
      'VMain',
      'VNavigationDrawer',
      'VNumberInput',
      'VSnackbarQueue',
      'VTimePicker',
      'VTimeline'
    ])
  })
})

describe('pluginComponent', () => {
  function moduleUrl(code) {
    return URL.createObjectURL(new Blob([code], { type: 'text/javascript' }))
  }

  it('loads the plugin module', () => {
    const url = moduleUrl("export default { name: 'Panel', render() { return 'plugin loaded' } }")
    const def = pluginComponent({ key: 'panel', component: url })

    expect(def.key).to.equal('panel')

    cy.mount(def.component)
    cy.contains('plugin loaded').should('exist')
    cy.get('.plugin-error').should('not.exist')
    cy.then(() => URL.revokeObjectURL(url))
  })

  it('shows a fallback if the plugin module fails to load', () => {
    const def = pluginComponent({ component: moduleUrl('export default ;') })

    cy.mount(def.component)
    cy.get('.plugin-error').should('exist')
  })
})
