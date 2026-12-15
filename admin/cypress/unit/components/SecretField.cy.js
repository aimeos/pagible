import { h, ref } from 'vue'
import SecretField from '../../../js/components/SecretField.vue'

function mountSecret(modelValue, readonly = false) {
  const value = ref(modelValue)
  const onUpdate = cy.spy().as('update')
  const Host = {
    render: () => h(SecretField, {
      modelValue: value.value,
      readonly,
      'onUpdate:modelValue': (v) => { onUpdate(v); value.value = v },
    })
  }

  return cy.mount(Host)
}

describe('SecretField', () => {
  it('never shows the saved secret', () => {
    mountSecret(true)
    cy.get('input[type="password"]').should('have.value', '').and('have.attr', 'placeholder').and('contain', 'Saved')
  })

  it('is never filled with saved logins by the browser', () => {
    mountSecret(true)
    cy.get('input[type="password"]').should('have.attr', 'autocomplete', 'new-password')
  })

  it('keeps the saved secret if the input is cleared', () => {
    mountSecret(true)
    cy.get('input[type="password"]').type('new')
    cy.get('@update').should('have.been.calledWith', 'new')
    cy.get('input[type="password"]').clear()
    cy.get('@update').its('lastCall.args.0').should('equal', true)
  })

  it('removes the saved secret', () => {
    mountSecret(true)
    cy.get('.btn-remove').click()
    cy.get('@update').should('have.been.calledWith', false)
    cy.get('.btn-remove').should('not.exist')
    cy.get('input[type="password"]').should('not.have.attr', 'placeholder', 'Saved, enter a new value to replace it')
  })

  it('has no remove button without saved secret or when readonly', () => {
    mountSecret(false)
    cy.get('.btn-remove').should('not.exist')
    mountSecret(true, true)
    cy.get('.btn-remove').should('not.exist')
  })
})
