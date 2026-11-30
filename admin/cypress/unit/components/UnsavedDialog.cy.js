import CmsModal from '../../../js/components/Modal.vue'
import { unsaved } from '../../../js/modal'

describe('UnsavedDialog', () => {
  let result

  const open = (save = () => Promise.resolve(true)) => {
    cy.mount(CmsModal).then(() => {
      result = unsaved(save)
    })
  }

  beforeEach(() => {
    cy.viewport(1000, 700)
  })

  it('shows icon and text side by side if wide enough', () => {
    open()

    cy.get('.dialog-warning .v-icon').then(($icon) => {
      const icon = $icon[0].getBoundingClientRect()
      const text = document.querySelector('#unsaved-description').getBoundingClientRect()

      expect(text.left).to.be.greaterThan(icon.right)
      expect(text.top).to.be.lessThan(icon.bottom)
    })
  })

  it('stacks icon and text if too narrow', () => {
    open()

    cy.get('.dialog-warning').invoke('css', 'width', '200px')
    cy.get('.dialog-warning .v-icon').then(($icon) => {
      const icon = $icon[0].getBoundingClientRect()
      const text = document.querySelector('#unsaved-description').getBoundingClientRect()

      expect(text.top).to.be.at.least(icon.bottom)
    })
  })

  it('resolves true on discard and false on cancel', () => {
    open()
    cy.contains('.v-dialog:visible .v-btn', 'Discard').click()
    cy.then(() => result).should('equal', true)

    open()
    cy.contains('.v-dialog:visible .v-btn', 'Cancel').click()
    cy.then(() => result).should('equal', false)
  })

  it('stays open if saving fails and resolves true after saving', () => {
    const save = cy.stub().resolves(false)
    let settled = false

    open(save)
    cy.then(() => {
      result.then(() => (settled = true))
    })
    cy.contains('.v-dialog:visible .v-btn', 'Save & leave').click()
    cy.wrap(save).should('have.been.calledOnce')
    cy.then(() => expect(settled).to.be.false)
    cy.get('.v-dialog:visible').should('exist')

    cy.then(() => save.resolves(true))
    cy.contains('.v-dialog:visible .v-btn', 'Save & leave').click()
    cy.then(() => result).should('equal', true)
  })
})
