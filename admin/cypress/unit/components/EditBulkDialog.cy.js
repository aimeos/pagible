import EditBulkDialog from '../../../js/components/EditBulkDialog.vue'

function mountDialog(props = {}) {
  const onClose = cy.spy().as('close')
  return cy.mount(EditBulkDialog, { props: { modelValue: true, count: 2, type: 'element', onClose, ...props } })
}

describe('EditBulkDialog', () => {
  it('closes with the chosen language', () => {
    mountDialog().then(({ wrapper }) => {
      cy.get('.btn-apply').should('be.disabled').then(() => {
        wrapper.findComponent(EditBulkDialog).vm.set('lang', 'de')
      })
      cy.get('.btn-apply').should('be.enabled').click()
      cy.get('@close').should('have.been.calledOnceWith', { lang: 'de' })
    })
  })

  it('requires a language if the language is enabled', () => {
    mountDialog()
    cy.get('.prop.lang input[type="checkbox"]').check({ force: true })
    cy.get('.btn-apply').should('be.disabled')
  })

  it('hides the tag field for elements', () => {
    mountDialog()
    cy.get('.prop.tag').should('not.exist')
    cy.get('.prop.lang').should('exist')
  })

  it('closes with the entered tag only', () => {
    mountDialog({ type: 'file' })
    cy.get('.btn-apply').should('be.disabled')
    cy.get('.prop.tag input[type="text"]').type('deck-1')
    cy.get('.prop.tag').should('have.class', 'on')
    cy.get('.btn-apply').should('be.enabled').click({ force: true })
    cy.get('@close').should('have.been.calledOnceWith', { tag: 'deck-1' })
  })

  it('clears the tag if enabled without a value', () => {
    mountDialog({ type: 'file' })
    cy.get('.prop.tag input[type="checkbox"]').check({ force: true })
    cy.get('.btn-apply').should('be.enabled').click({ force: true })
    cy.get('@close').should('have.been.calledOnceWith', { tag: '' })
  })

  it('closes with the language and the tag', () => {
    mountDialog({ type: 'file' }).then(({ wrapper }) => {
      wrapper.findComponent(EditBulkDialog).vm.set('lang', 'de')
    })
    cy.get('.prop.tag input[type="text"]').type('deck-1')
    cy.get('.btn-apply').click({ force: true })
    cy.get('@close').should('have.been.calledOnceWith', { lang: 'de', tag: 'deck-1' })
  })

  it('reports the dismissal to the modal host', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(EditBulkDialog, { props: { modelValue: true, count: 2, type: 'element', 'onUpdate:modelValue': onUpdate } })

    cy.get('.v-toolbar .v-btn').last().click()
    cy.get('@update').should('have.been.calledOnceWith', false)
  })
})
