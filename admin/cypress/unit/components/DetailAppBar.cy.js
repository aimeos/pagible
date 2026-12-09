import { h, reactive } from 'vue'
import { VLayout } from 'vuetify/components'
import DetailAppBar from '../../../js/components/DetailAppBar.vue'
import { useDrawerStore, useUserStore, useViewStack } from '../../../js/stores'
import { keydown } from '../../../js/shortcuts'
import '../../../js/assets/base.css'

describe('DetailAppBar', () => {
  function mount(props = {}) {
    const onSave = cy.stub().as('save')
    const attrs = { type: 'page', label: 'Page', name: 'Home', stacked: true, onSave, ...props }

    cy.mount(
      { render: () => h(VLayout, () => h(DetailAppBar, attrs)) },
      {
        global: {
          plugins: [{
            install() {
              useUserStore().me = { permission: { 'page:save': true, 'page:publish': true } }
            }
          }]
        }
      }
    )
  }

  const press = (key, opts = {}) => cy.window().then(() => {
    keydown(new KeyboardEvent('keydown', { key, cancelable: true, ...opts }))
  })

  it('saves on Ctrl+S when there are unsaved changes', () => {
    mount({ dirty: true })
    cy.get('.menu-save').should('have.attr', 'aria-keyshortcuts')
    press('s', { ctrlKey: true })
    cy.get('@save').should('have.been.calledOnce')
  })

  it('does nothing on Ctrl+S without changes', () => {
    mount({ dirty: false })
    cy.get('.menu-save').should('be.disabled')
    press('s', { ctrlKey: true })
    cy.get('@save').should('not.have.been.called')
  })

  it('does nothing on Ctrl+S while saving', () => {
    mount({ dirty: true, saving: true })
    cy.get('.menu-save').should('exist')
    press('s', { ctrlKey: true })
    cy.get('@save').should('not.have.been.called')
  })

  it('opens the publish menu with the publish button focused on Ctrl+Shift+S', () => {
    mount({ dirty: true })
    cy.get('.menu-publish').should('exist')
    press('S', { ctrlKey: true, shiftKey: true })
    cy.get('.menu-publish-now').should('be.visible').and('have.focus')
    cy.get('@save').should('not.have.been.called')
  })

  it('does not open the publish menu when nothing can be published', () => {
    mount({ published: true, dirty: false })
    cy.get('.menu-publish').should('be.disabled')
    press('S', { ctrlKey: true, shiftKey: true })
    cy.get('.menu-publish-now').should('not.exist')
  })

  it('goes back on Esc', () => {
    mount()
    cy.get('.btn-back').should('exist')
    cy.then(() => cy.stub(useViewStack(), 'closeView').as('close'))
    press('Escape')
    cy.get('@close').should('have.been.calledOnce')
  })

  it('closes an open panel of the view on Esc instead of going back', () => {
    const escape = cy.stub().returns(true).as('escape')
    mount({ escape })
    cy.get('.btn-back').should('exist')
    cy.then(() => cy.stub(useViewStack(), 'closeView').as('close'))
    press('Escape')
    cy.get('@escape').should('have.been.calledOnce')
    cy.get('@close').should('not.have.been.called')
  })

  it('requests the previous and next tab with [ and ]', () => {
    const onTab = cy.stub().as('tab')

    mount({ onTab })
    cy.get('.btn-back').should('exist')

    press(']')
    press('[')
    cy.get('@tab').should('have.been.calledTwice').then((stub) => {
      expect(stub.firstCall.args[0]).to.equal(1)
      expect(stub.secondCall.args[0]).to.equal(-1)
    })
  })

  it('toggles the side panel with \\', () => {
    mount()
    cy.get('.btn-sidemenu').should('exist').then(() => {
      const drawer = useDrawerStore()
      const before = drawer.aside

      keydown(new KeyboardEvent('keydown', { key: '\\', cancelable: true }))
      expect(drawer.aside).to.equal(!before)
    })
  })

  it('keeps the save and publish buttons round after saving and publishing', () => {
    const attrs = reactive({ type: 'page', label: 'Page', name: 'Home', dirty: true, saving: false, publishing: false })

    cy.mount(
      { render: () => h(VLayout, () => [h(DetailAppBar, attrs)]) },
      {
        global: {
          plugins: [{
            install() {
              useUserStore().me = { permission: { 'page:save': true, 'page:publish': true } }
            }
          }]
        }
      }
    )

    cy.then(() => (attrs.saving = true)).wait(50)
    cy.then(() => Object.assign(attrs, { saving: false, dirty: false }))
    cy.get('.menu-save.saved .v-btn__underlay').should('have.css', 'border-radius', '50%')

    cy.then(() => (attrs.publishing = true)).wait(50)
    cy.then(() => Object.assign(attrs, { publishing: false, published: true }))
    cy.get('.menu-publish.v-btn--disabled .v-btn__underlay').should('have.css', 'border-radius', '50%')
  })
})
