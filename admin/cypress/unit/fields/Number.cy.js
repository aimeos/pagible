import Number from '../../../js/fields/Number.vue'

describe('Number', () => {
  it('renders a number input', () => {
    cy.mount(Number, { props: { config: {} } })
    cy.get('.v-number-input').should('exist')
  })

  it('displays the modelValue', () => {
    cy.mount(Number, { props: { modelValue: 42, config: {} } })
    cy.get('input').should('have.value', '42')
  })

  it('uses config.default when no modelValue is provided', () => {
    cy.mount(Number, { props: { config: { default: 10 } } })
    cy.get('input').should('have.value', '10')
  })

  it('keeps optional values empty', () => {
    cy.mount(Number, { props: { config: {} } })
    cy.get('input').should('have.value', '')
  })

  it('emits null when an optional value is cleared', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(Number, {
      props: { config: {}, modelValue: 7, 'onUpdate:modelValue': onUpdate }
    })
    cy.get('input').clear().blur()
    cy.get('@update').should('have.been.calledWith', null)
  })

  it('shows placeholder from config', () => {
    cy.mount(Number, { props: { config: { placeholder: 'Enter number' } } })
    cy.get('input').should('have.attr', 'placeholder', 'Enter number')
  })

  it('emits error:false when value is present and required', () => {
    const onError = cy.spy().as('error')
    cy.mount(Number, {
      props: { config: { required: true }, modelValue: 5, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:false when the required value is 0', () => {
    const onError = cy.spy().as('error')
    cy.mount(Number, {
      props: { config: { required: true }, modelValue: 0, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when the required value is missing', () => {
    const onError = cy.spy().as('error')
    cy.mount(Number, {
      props: { config: { required: true }, modelValue: null, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits update:modelValue when the value changes', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(Number, {
      props: { config: {}, 'onUpdate:modelValue': onUpdate }
    })
    cy.get('input').clear().type('7')
    cy.get('input').blur()
    cy.get('@update').should('have.been.called')
  })

  it('limits fractional digits using config.precision', () => {
    cy.mount(Number, {
      props: { config: { precision: 2, step: 0.01 } }
    })
    cy.get('input').type('19.999').blur()
    cy.get('input').should('have.value', '19.99')
  })

  it('is readonly when readonly prop is true', () => {
    cy.mount(Number, { props: { config: {}, readonly: true } })
    cy.get('input').should('have.attr', 'readonly')
  })

  it('hides the clear button when required', () => {
    cy.mount(Number, { props: { config: { required: true }, modelValue: 5 } })
    cy.get('.v-field__clearable').should('not.exist')
  })

  it('reports invalid values without changing them if strict', () => {
    const cases = [
      [6400, { max: 3200 }, true],
      [-1, { min: 0 }, true],
      [7, { min: 0, step: 5 }, true],
      [5, { min: 1, step: 5 }, true],
      [1.5, {}, true],
      [6, { min: 1, step: 5 }, false],
      [3.3, { min: 0.5, max: 5, step: 0.1 }, false],
      [48.137154, { min: -90, max: 90, step: 0.000001 }, false]
    ]

    cases.forEach(([modelValue, config, error]) => {
      const onUpdate = cy.spy()

      cy.mount(Number, { props: { modelValue, config: { ...config, strict: true }, 'onUpdate:modelValue': onUpdate } })
      cy.get('.v-input--error').should(error ? 'exist' : 'not.exist')
      cy.get('input').focus().should('have.value', String(modelValue)).blur().then(() => {
        onUpdate.args.forEach(([value]) => expect(value).to.equal(modelValue))
      })
    })
  })
})
