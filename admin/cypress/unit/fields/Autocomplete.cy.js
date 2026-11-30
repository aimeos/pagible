import Autocomplete from '../../../js/fields/Autocomplete.vue'
import { REQUEST_DELAY } from '../../../js/utils'

const staticOptions = [
  { label: 'Paris', value: 'paris' },
  { label: 'London', value: 'london' },
  { label: 'Berlin', value: 'berlin' }
]

describe('Autocomplete', () => {
  it('renders an autocomplete field', () => {
    cy.mount(Autocomplete, { props: { config: { options: staticOptions } } })
    cy.get('.v-autocomplete').should('exist')
  })

  it('displays the selected modelValue', () => {
    cy.mount(Autocomplete, {
      props: {
        modelValue: { label: 'Paris', value: 'paris' },
        config: { options: staticOptions, 'item-title': 'label', 'item-value': 'value' }
      }
    })
    cy.get('.v-autocomplete').should('contain', 'Paris')
  })

  it('shows "No data available" when there are no options', () => {
    cy.mount(Autocomplete, { props: { config: { options: [] } } })
    cy.get('.v-autocomplete').click()
    cy.contains('No data available').should('be.visible')
  })

  it('shows a custom empty text from config', () => {
    cy.mount(Autocomplete, {
      props: { config: { options: [], 'empty-text': 'Nothing here' } }
    })
    cy.get('.v-autocomplete').click()
    cy.contains('Nothing here').should('be.visible')
  })

  it('shows static options when the menu opens', () => {
    cy.mount(Autocomplete, { props: { config: { options: staticOptions } } })
    cy.get('.v-autocomplete').click()
    cy.contains('.v-list-item', 'Paris').should('be.visible')
    cy.contains('.v-list-item', 'London').should('be.visible')
  })

  it('accepts scalar GraphQL result lists', () => {
    cy.mount(Autocomplete, {
      props: {
        config: {
          'api-type': 'GQL',
          query: 'query{access}',
          'list-key': 'access',
          'item-value': 'value'
        }
      },
      global: {
        mocks: {
          $apollo: {
            query: () => Promise.resolve({ data: { access: ['member', 'premium'] } })
          }
        }
      }
    })
    cy.get('.v-autocomplete').click()
    cy.contains('.v-list-item', 'member').should('be.visible')
    cy.contains('.v-list-item', 'premium').should('be.visible')
  })

  it('emits error:true when required and value is null', () => {
    const onError = cy.spy().as('error')
    cy.mount(Autocomplete, {
      props: { config: { required: true }, modelValue: null, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when required and value is present', () => {
    const onError = cy.spy().as('error')
    cy.mount(Autocomplete, {
      props: {
        config: { required: true },
        modelValue: 'paris',
        onError
      }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('renders chips for multiple selection', () => {
    cy.mount(Autocomplete, {
      props: {
        modelValue: ['paris', 'london'],
        config: { options: staticOptions, multiple: true }
      }
    })
    cy.get('.v-chip').should('have.length', 2)
  })

  it('renders with a placeholder config without errors', () => {
    cy.mount(Autocomplete, {
      props: { config: { options: staticOptions, placeholder: 'Search cities' } }
    })
    cy.get('.v-autocomplete').should('exist')
  })

  it('is readonly when readonly prop is true', () => {
    cy.mount(Autocomplete, { props: { config: { options: staticOptions }, readonly: true } })
    cy.get('.v-input--readonly').should('exist')
  })

  it('resets loading after a failed request', () => {
    cy.mount(Autocomplete, {
      props: { config: { 'api-type': 'GQL', query: 'query{access}' } },
      global: { mocks: { $apollo: { query: () => Promise.reject(new Error('failed')) } } }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Autocomplete).vm
      vm.load('a')
      expect(vm.loading).to.equal(true)
      cy.wrap(vm).its('loading').should('equal', false)
    })
  })

  it('resets loading for an invalid configured query', () => {
    const query = cy.stub()

    cy.mount(Autocomplete, {
      props: { config: { 'api-type': 'GQL', query: 'query{' } },
      global: { mocks: { $apollo: { query }, $log: cy.stub().as('log') } }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Autocomplete).vm

      expect(() => vm.load('a')).not.to.throw()
      cy.wrap(vm).its('loading').should('equal', false)
      cy.get('@log').should('have.been.called').then(() => {
        expect(query).not.to.have.been.called
      })
    })
  })

  it('ignores stale responses of older requests', () => {
    const resolvers = []
    cy.mount(Autocomplete, {
      props: { config: { 'api-type': 'GQL', query: 'query{access}', 'list-key': 'access' } },
      global: {
        mocks: { $apollo: { query: () => new Promise((resolve) => resolvers.push(resolve)) } }
      }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Autocomplete).vm
      vm.load('a')
      vm.load('ab')

      cy.wrap(resolvers).should('have.length', 2).then(() => resolvers[1]({ data: { access: ['new'] } }))
      cy.wrap(vm).its('list').should('deep.equal', ['new']).then(() => {
        resolvers[0]({ data: { access: ['old'] } })
      })
      cy.wrap(vm).its('loading').should('equal', false)
      cy.wrap(vm).its('list').should('deep.equal', ['new'])
    })
  })

  it('maps REST results to the entries', () => {
    cy.window().then((win) => {
      cy.stub(win, 'fetch').resolves({ ok: true, json: () => Promise.resolve({ result: [{ name: 'Rome' }] }) }).as('fetch')
    })
    cy.mount(Autocomplete, {
      props: { config: { 'api-type': 'REST', url: '/search?q=_term_', 'list-key': 'result', 'item-value': 'name' } }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Autocomplete).vm
      vm.load('r o')
      cy.get('@fetch').should('have.been.calledWith', '/search?q=r%20o')
      cy.wrap(vm).its('list').should('deep.equal', ['Rome'])
      cy.wrap(vm).its('loading').should('equal', false)
    })
  })

  it('reuses the loaded entries for the same term until a request fails', () => {
    const query = cy.stub().resolves({ data: { access: ['member'] } })

    cy.mount(Autocomplete, {
      props: { config: { 'api-type': 'GQL', query: 'query{access}', 'list-key': 'access' } },
      global: { mocks: { $apollo: { query } } }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Autocomplete).vm

      vm.load('')
      cy.wrap(vm).its('list').should('deep.equal', ['member']).then(() => {
        vm.load('')
        expect(query).to.have.been.calledOnce

        query.rejects(new Error('failed'))
        vm.load('m')
      })
      cy.wrap(vm).its('loading').should('equal', false).then(() => {
        vm.load('')
      })
      // the request is sent asynchronously
      cy.wrap(query).should('have.been.calledThrice')
    })
  })

  it('accepts an array as modelValue without prop warnings', () => {
    cy.window().then((win) => cy.spy(win.console, 'warn').as('warn'))
    cy.mount(Autocomplete, {
      props: { modelValue: [staticOptions[0]], config: { options: staticOptions, multiple: true } }
    })
    cy.get('@warn').should((spy) => {
      expect(spy.getCalls().some((call) => String(call.args[0]).includes('Invalid prop'))).to.equal(false)
    })
  })

  it('searches only when the menu opens', () => {
    cy.mount(Autocomplete, {
      props: { config: { 'api-type': 'GQL', query: 'query{access}' } },
      global: { mocks: { $apollo: { query: () => Promise.resolve({ data: {} }) } } }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Autocomplete).vm
      const spy = cy.spy().as('search')
      spy.cancel = () => {}
      vm.debouncedLoad = spy

      const field = wrapper.findComponent({ name: 'VAutocomplete' })
      field.vm.$emit('update:menu', false)
      expect(spy).not.to.have.been.called
      field.vm.$emit('update:menu', true)
      expect(spy).to.have.been.calledOnceWith('')
    })
  })

  it('loads entries for a set value only after typing', () => {
    const query = cy.stub().resolves({ data: { access: ['member'] } }).as('query')

    cy.mount(Autocomplete, {
      props: { modelValue: 'member', config: { 'api-type': 'GQL', query: 'query{access(term:_term_)}', 'list-key': 'access' } },
      global: { mocks: { $apollo: { query } } }
    })
    cy.wait(REQUEST_DELAY + 100)
    cy.get('@query').should('not.have.been.called')

    cy.get('input[role="combobox"]').type('m')
    cy.get('@query').should('have.been.called')
  })

  it('does not load entries when the value changes externally', () => {
    const query = cy.stub().resolves({ data: { access: [] } }).as('query')

    cy.mount(Autocomplete, {
      props: { modelValue: 'member', config: { 'api-type': 'GQL', query: 'query{access}', 'list-key': 'access' } },
      global: { mocks: { $apollo: { query } } }
    }).then(({ wrapper }) => wrapper.setProps({ modelValue: 'premium' }))
    cy.wait(REQUEST_DELAY + 100)
    cy.get('@query').should('not.have.been.called')
  })

  it('uses config.default only when no value is set', () => {
    cy.mount(Autocomplete, { props: { config: { options: staticOptions, default: 'paris' } } })
    cy.get('.v-autocomplete').should('contain', 'Paris')
  })

  it('keeps a cleared selection empty instead of showing the default', () => {
    cy.mount(Autocomplete, { props: { modelValue: null, config: { options: staticOptions, default: 'paris' } } })
    cy.get('.v-autocomplete').should('not.contain', 'Paris')
  })
})
