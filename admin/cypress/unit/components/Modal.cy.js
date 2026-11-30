import CmsModal from '../../../js/components/Modal.vue'
import { confirm, dialogs, dismiss } from '../../../js/modal'

// test utils stub transitions, the host removes closed dialogs after their fade-out only
const mount = () => cy.mount(CmsModal, { global: { stubs: { transition: false } } })

describe('Modal', () => {
  beforeEach(() => {
    cy.viewport(1000, 700)
  })

  afterEach(() => {
    dismiss()
  })

  it('stacks a confirmation opened from a dialog on top of it', () => {
    let outer
    let inner

    mount().then(() => {
      outer = confirm.ask('Outer', 'Outer question?')
      inner = confirm.ask('Inner', 'Inner question?')
    })

    cy.get('.v-dialog.v-overlay--active').should('have.length', 2)
    cy.contains('.v-dialog.v-overlay--active .btn-confirm', 'Inner').click()
    cy.then(() => inner).should('equal', true)

    // the outer dialog stays open and is removed after its own fade-out only
    cy.get('.v-dialog.v-overlay--active').should('have.length', 1)
    cy.contains('.v-dialog.v-overlay--active .v-toolbar-title', 'Outer').should('exist')
    cy.wrap(dialogs).should('have.length', 1)

    cy.contains('.v-dialog.v-overlay--active .v-btn', 'Cancel').click()
    cy.then(() => outer).should('equal', false)
    cy.wrap(dialogs).should('have.length', 0)
  })

  it('resolves with false if dismissed by the close button of the dialog', () => {
    let result

    mount().then(() => {
      result = confirm.ask('Outer', 'Outer question?')
    })

    cy.get('.v-dialog.v-overlay--active .v-toolbar .v-btn').click()
    cy.then(() => result).should('equal', false)
    cy.wrap(dialogs).should('have.length', 0)
  })

  it('dismisses all dialogs at once', () => {
    let results

    mount().then(() => {
      results = [confirm.ask('Outer', 'Outer question?'), confirm.ask('Inner', 'Inner question?')]
    })

    cy.get('.v-dialog.v-overlay--active').should('have.length', 2).then(() => {
      dismiss()
      return Promise.all(results)
    }).should('deep.equal', [false, false])

    cy.get('.v-dialog.v-overlay--active').should('not.exist')
    cy.wrap(dialogs).should('have.length', 0)
  })
})
