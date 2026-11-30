import PageBulkDialog from '../../../js/components/PageBulkDialog.vue'
import { useSchemaStore } from '../../../js/stores'
import { keydown } from '../../../js/shortcuts'

// created() calls schemas.load() which would fire a real GraphQL query,
// it's stubbed so the component test stays offline
function mountDialog(props) {
  return cy.mount(PageBulkDialog, {
    props: { modelValue: true, ...props },
    global: {
      plugins: [{
        install() {
          useSchemaStore().load = () => Promise.resolve()
        }
      }],
    },
  })
}

describe('PageBulkDialog', () => {
  it('opens the status dropdown and shows options on a real click', () => {
    // the dialog is taller than the default component-test viewport; enlarge it
    // so the status field (the realClick target) is within the viewport
    cy.viewport(1000, 800)
    mountDialog({ count: 2 })
    cy.get('.v-dialog').should('exist')
    cy.get('.prop').first().find('.v-field').realClick()
    cy.get('.v-overlay-container [role="option"]').should('have.length.gte', 1)
  })

  it('limits selected and recursive page changes to one thousand pages', () => {
    mountDialog({ count: 1, descendants: 1000 })
    cy.get('.prop').first().find('input[type="checkbox"]').check({ force: true })
    cy.get('.btn-apply').should('be.enabled')
    cy.get('.btn-apply-recursive').should('be.disabled')
    cy.contains('Page bulk changes are limited to 1,000 pages').should('exist')

    mountDialog({ count: 1001, descendants: 0 })
    cy.get('.prop').first().find('input[type="checkbox"]').check({ force: true })
    cy.get('.btn-apply').should('be.disabled')
  })

  it('applies the changes with Ctrl+Enter once the input is valid', () => {
    const onClose = cy.stub().as('close')
    const press = () => cy.window().then(() => {
      keydown(new KeyboardEvent('keydown', { key: 'Enter', ctrlKey: true, cancelable: true }))
    })

    mountDialog({ count: 2, onClose })

    cy.get('.btn-apply').should('be.disabled').and('have.attr', 'data-confirm')
    press()
    cy.get('@close').should('not.have.been.called')

    cy.get('.prop').first().find('input[type="checkbox"]').check({ force: true })
    cy.get('.btn-apply').should('be.enabled')
    press()
    cy.get('@close').should('have.been.calledOnceWith', { input: { status: 1 }, descendants: false })
  })

  it('reports the dismissal to the modal host', () => {
    const onUpdate = cy.stub().as('update')

    mountDialog({ count: 2, 'onUpdate:modelValue': onUpdate })

    cy.get('.v-toolbar .v-btn').last().click()
    cy.get('@update').should('have.been.calledOnceWith', false)
  })

  it('ignores invalid values of unticked fields', () => {
    mountDialog({ count: 2 }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageBulkDialog).vm

      vm.set('domain', 'invalid domain')
      cy.get('.btn-apply').should('be.disabled').then(() => {
        vm.enabled.domain = false
        vm.set('status', 0)
      })
      cy.get('.btn-apply').should('not.be.disabled')
    })
  })
})
