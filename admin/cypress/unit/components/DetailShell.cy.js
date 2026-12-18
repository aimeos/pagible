import { h } from 'vue'
import { VLayout, VTab } from 'vuetify/components'
import DetailShell from '../../../js/components/DetailShell.vue'

const stub = { render: () => h('div') }
const stubs = { AsideMeta: stub, DetailAppBar: stub, DetailRefs: stub }

describe('DetailShell', () => {
  function mount(tabs, slots) {
    cy.window().then((win) => cy.spy(win.console, 'warn').as('warn'))
    cy.mount(
      { render: () => h(VLayout, () => h(DetailShell, { bar: { type: 'element' }, item: {}, label: 'Element', tab: 'element', tabs }, slots)) },
      { global: { stubs } }
    )
  }

  it('renders the built-in and "Used by" tabs without warning', () => {
    mount({ element: 100, refs: 200 }, { 'tab-element': () => h(VTab, { value: 'element' }, () => 'Element') })

    cy.get('.detail-tabs .v-tab').should('have.length', 2)
    cy.get('@warn').should('not.have.been.calledWithMatch', 'DetailShell:')
  })

  it('warns about tabs without slot', () => {
    mount({ element: 100, missing: 200 }, { 'tab-element': () => h(VTab, { value: 'element' }, () => 'Element') })

    cy.get('@warn').should('have.been.calledWithMatch', 'missing slot "tab-missing"')
  })
})
