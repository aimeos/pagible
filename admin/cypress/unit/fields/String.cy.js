import { h, ref } from 'vue'
import StringField from '../../../js/fields/String.vue'
import '../../../js/assets/base.css'

describe('String (textarea)', () => {
  it('renders a textarea', () => {
    cy.mount(StringField, { props: { config: {} } })
    cy.get('.v-textarea').should('exist')
  })

  it('displays the modelValue', () => {
    cy.mount(StringField, { props: { modelValue: 'Hello world', config: {} } })
    cy.get('textarea').first().should('have.value', 'Hello world')
  })

  it('uses config.default when no modelValue is provided', () => {
    cy.mount(StringField, { props: { config: { default: 'Default text' } } })
    cy.get('textarea').first().should('have.value', 'Default text')
  })

  it('shows a character counter when config.max is set', () => {
    cy.mount(StringField, {
      props: { modelValue: 'hi', config: { max: 100 } }
    })
    cy.get('.v-counter').should('exist')
  })

  it('always shows the hint from config', () => {
    cy.mount(StringField, { props: { config: { hint: 'Short summary' } } })
    cy.get('.v-messages__message').should('be.visible').and('contain', 'Short summary')
  })

  it('applies a custom CSS class from config', () => {
    cy.mount(StringField, { props: { config: { class: 'custom-cls' } } })
    cy.get('.custom-cls').should('exist')
  })

  it('emits error:true when value is shorter than config.min', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: 'Hi', config: { min: 5 }, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when empty with config.min but not required', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: '', config: { min: 5 }, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when empty and config.required is set', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: '', config: { required: true }, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when value meets config.min', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: 'Hello', config: { min: 5 }, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when value exceeds config.max', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: 'Too long text here', config: { max: 5 }, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:true when value does not match config.pattern', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: 'EU1', config: { pattern: '^[A-Z]{3}$' }, onError },
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when empty with config.pattern but not required', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, {
      props: { modelValue: '', config: { pattern: '^[A-Z]{3}$' }, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits update:modelValue as the user types', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(StringField, {
      props: { config: {}, 'onUpdate:modelValue': onUpdate }
    })
    cy.get('textarea').first().type('new text')
    cy.get('@update').should('have.been.called')
  })

  it('normalizes emitted values to uppercase', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(StringField, {
      props: { config: { uppercase: true }, 'onUpdate:modelValue': onUpdate },
    })
    cy.get('textarea').first().type('eur')
    cy.get('@update').should('have.been.calledWith', 'EUR')
  })

  it('is readonly when readonly prop is true', () => {
    cy.mount(StringField, { props: { config: {}, readonly: true } })
    cy.get('.v-input--readonly').should('exist')
  })

  it('emits an empty string on clear so the default is not shown again', () => {
    const value = ref('Changed')
    const onUpdate = cy.spy().as('update')
    const Host = {
      render: () => h(StringField, {
        modelValue: value.value,
        config: { default: 'Default' },
        'onUpdate:modelValue': (v) => { onUpdate(v); value.value = v },
      })
    }

    cy.mount(Host)
    cy.get('.v-field__clearable .v-icon').click({ force: true })
    cy.get('@update').should('have.been.calledWith', '')
    cy.get('textarea').first().should('have.value', '')
  })

  it('has no clear button when readonly', () => {
    cy.mount(StringField, { props: { modelValue: 'Text', config: {}, readonly: true } })
    cy.get('.v-field__clearable').should('not.exist')
  })

  it('requires no new value if a secret is saved', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, { props: { modelValue: true, config: { secret: true, required: true }, onError } })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('requires a value if no secret is saved', () => {
    const onError = cy.spy().as('error')
    cy.mount(StringField, { props: { modelValue: false, config: { secret: true, required: true }, onError } })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('renders secrets as password without the default', () => {
    cy.mount(StringField, { props: { modelValue: true, config: { secret: true, default: 'Default', max: 1000 } } })
    cy.get('textarea').should('not.exist')
    cy.get('input[type="password"]').should('have.value', '').and('have.attr', 'maxlength', '1000')
  })

  it('supports Unicode and legacy patterns', () => {
    // the last one is only valid without Unicode mode
    const cases = [['^\\p{Lu}', 'Ärger', false], ['^\\p{Lu}', 'ärger', true], ['^[a-z]+\\-1$', 'a-1', false]]

    cases.forEach(([pattern, modelValue, error]) => {
      cy.mount(StringField, { props: { modelValue, config: { pattern } } })
      cy.get('.v-input--error').should(error ? 'exist' : 'not.exist')
    })
  })
})
