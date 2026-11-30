import EditBulkDialog from '../../../js/components/EditBulkDialog.vue'

function mountDialog() {
  const onClose = cy.spy().as('close')
  return cy.mount(EditBulkDialog, { props: { modelValue: true, count: 2, onClose } })
}

describe('EditBulkDialog', () => {
  it('closes with the chosen language', () => {
    mountDialog().then(({ wrapper }) => {
      cy.get('.btn-apply').should('be.disabled').then(() => {
        wrapper.findComponent(EditBulkDialog).vm.lang = 'de'
      })
      cy.get('.btn-apply').should('be.enabled').click()
      cy.get('@close').should('have.been.calledOnceWith', 'de')
    })
  })

  it('reports the dismissal to the modal host', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(EditBulkDialog, { props: { modelValue: true, count: 2, 'onUpdate:modelValue': onUpdate } })

    cy.get('.v-toolbar .v-btn').last().click()
    cy.get('@update').should('have.been.calledOnceWith', false)
  })
})
