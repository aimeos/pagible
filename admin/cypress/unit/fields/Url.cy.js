import { h, ref } from 'vue'
import Url from '../../../js/fields/Url.vue'
import { useUserStore } from '../../../js/stores'
import { REQUEST_DELAY } from '../../../js/utils'

// lets the user see the pages, which are only searched with this permission
const allowed = { install: () => (useUserStore().me = { permission: { 'page:view': true } }) }

describe('Url', () => {
  it('renders a combobox with ltr class', () => {
    cy.mount(Url, { props: { config: {} } })
    cy.get('.v-combobox.ltr').should('exist')
  })

  it('displays the modelValue', () => {
    cy.mount(Url, { props: { modelValue: 'https://example.com', config: {} } })
    cy.get('input[role="combobox"]').should('have.value', 'https://example.com')
  })

  it('attaches link attribute options to external URLs', () => {
    const onRel = cy.spy().as('rel')

    cy.mount(Url, {
      props: {
        modelValue: 'https://example.com',
        config: { rel: true },
        'onUpdate:rel': onRel
      }
    })

    cy.get('.url-field').should('exist')
    cy.get('.link-rel').click()
    cy.get('.v-list-item').contains('Sponsored').click()
    cy.get('@rel').should('have.been.calledWith', 'sponsored')
  })

  it('does not offer link attributes for internal URLs', () => {
    cy.mount(Url, { props: { modelValue: '/internal', config: { rel: true } } })
    cy.get('.link-rel').should('not.exist')
  })

  it('does not offer link attributes unless enabled by the schema', () => {
    cy.mount(Url, { props: { modelValue: 'https://example.com', config: {} } })
    cy.get('.link-rel').should('not.exist')
  })

  it('places link attributes beside the URL if the field is wide enough', () => {
    cy.mount(Url, { props: { modelValue: 'https://example.com', config: { rel: true } } })
    cy.get('.url-field').invoke('css', 'width', '800px')

    cy.get('.url-input').should(($input) => {
      const input = $input[0].getBoundingClientRect()
      const rel = Cypress.$('.link-rel')[0].getBoundingClientRect()

      expect(rel.top).to.be.closeTo(input.top, 1)
      expect(rel.left).to.be.closeTo(input.right, 1)
    })
  })

  it('places link attributes below the URL if the field is narrow', () => {
    cy.mount(Url, { props: { modelValue: 'https://example.com', config: { rel: true } } })
    cy.get('.url-field').invoke('css', 'width', '400px')

    cy.get('.url-input').should(($input) => {
      const input = $input[0].getBoundingClientRect()
      const rel = Cypress.$('.link-rel')[0].getBoundingClientRect()

      expect(rel.top).to.be.closeTo(input.bottom, 1)
      expect(rel.left).to.be.closeTo(input.left, 1)
      expect(rel.width).to.be.closeTo(input.width, 1)
    })
  })

  it('displays the selected external link attribute', () => {
    cy.mount(Url, {
      props: { modelValue: 'https://example.com', rel: 'nofollow', config: { rel: true } }
    })

    cy.get('.link-rel').should('contain', 'Nofollow')
  })

  it('uses config.default when no modelValue is supplied', () => {
    cy.mount(Url, { props: { config: { default: 'https://default.com' } } })
    cy.get('input[role="combobox"]').should('have.value', 'https://default.com')
  })

  it('renders with a placeholder config without errors', () => {
    cy.mount(Url, { props: { config: { placeholder: 'https://…' } } })
    cy.get('.v-combobox').should('exist')
  })

  it('emits error:false for a valid URL', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: 'https://example.com', config: {}, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true for an invalid URL', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: 'not a url!!', config: {}, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false for an empty value when not required', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: '', config: { required: false }, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when required and value is empty', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: '', config: { required: true }, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('accepts relative paths as valid', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: '/some/path', config: {}, onError }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('rejects relative paths when an absolute URL is required', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: '/some/path', config: { absolute: true }, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('rejects an absolute URL without slashes', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: { modelValue: 'https:example.com', config: { absolute: true }, onError }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('accepts an allowed absolute URL when required', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: {
        modelValue: 'https://example.com/security',
        config: { absolute: true, allowed: ['https'] },
        onError
      }
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('accepts fragment and query links as valid', () => {
    for (const value of ['#contact', '?dialog=contact']) {
      const onError = cy.spy()
      cy.mount(Url, {
        props: { modelValue: value, config: {}, onError }
      })
      cy.wrap(onError).should('have.been.calledWith', false)
    }
  })

  it('rejects a URL with a disallowed schema', () => {
    const onError = cy.spy().as('error')
    cy.mount(Url, {
      props: {
        modelValue: 'ftp://example.com',
        config: { allowed: ['http', 'https'] },
        onError
      }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits update:modelValue as the user types', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(Url, {
      props: { config: {}, 'onUpdate:modelValue': onUpdate }
    })
    cy.get('input[role="combobox"]').type('https://new.com')
    cy.get('@update').should('have.been.called')
  })

  it('does not search pages for absolute URLs', () => {
    const query = cy.stub().resolves({ data: {} }).as('query')
    cy.mount(Url, {
      props: { config: { absolute: true } },
      global: { mocks: { $apollo: { query } }, plugins: [allowed] }
    })
    cy.get('input[role="combobox"]').type('abo')
    cy.get('@query').should('not.have.been.called')
  })

  it('is readonly when readonly prop is true', () => {
    cy.mount(Url, { props: { config: {}, readonly: true } })
    cy.get('input[role="combobox"]').should('have.attr', 'readonly')
  })

  it('searches paths by prefix and other input in all texts', () => {
    const query = cy.stub().resolves({ data: { pages: { data: [] } } })

    cy.mount(Url, {
      props: { config: {} },
      global: { mocks: { $apollo: { query } }, plugins: [allowed] }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm

      vm.search('/case')
      expect(query.lastCall.args[0].variables.filter).to.deep.equal({ any: '/case' })

      vm.search('case')
      expect(query.lastCall.args[0].variables.filter).to.deep.equal({ any: 'case' })
    })
  })

  it('does not search pages the user may not see', () => {
    const query = cy.stub().resolves({ data: { pages: { data: [] } } })

    cy.mount(Url, {
      props: { config: {} },
      global: { mocks: { $apollo: { query } }, plugins: [{ install: () => (useUserStore().me = { permission: {} }) }] }
    }).then(({ wrapper }) => {
      wrapper.findComponent(Url).vm.search('/case')
      expect(query).not.to.have.been.called
    })
  })

  it('does not search pages for external, anchor and query values', () => {
    const query = cy.stub().resolves({ data: { pages: { data: [] } } })

    cy.mount(Url, {
      props: { config: {} },
      global: { mocks: { $apollo: { query } }, plugins: [allowed] }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm

      for (const value of ['https://x.com', 'mailto:a@b.c', '//cdn.com', '#top', '?a=1']) {
        vm.search(value)
      }
      expect(query).not.to.have.been.called
    })
  })

  it('shows all suggestions returned by the server', () => {
    cy.mount(Url, { props: { config: {} } }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm
      vm.pages = ['/tips/use-case', '/blog']
    })
    cy.get('input[role="combobox"]').type('/case')
    cy.get('.v-list-item').should('have.length', 2)
  })

  it('ignores page suggestions of outdated searches', () => {
    const pending = []
    const query = cy.stub().callsFake(() => new Promise((resolve) => pending.push(resolve)))

    cy.mount(Url, {
      props: { config: {} },
      global: { mocks: { $apollo: { query } }, plugins: [allowed] }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm

      vm.search('fir')
      vm.search('first')

      pending[1]({ data: { pages: { data: [{ path: 'first' }] } } })
      pending[0]({ data: { pages: { data: [{ path: 'firewall' }] } } })

      return new Promise((resolve) => setTimeout(resolve, 0)).then(() => {
        expect(vm.pages).to.deep.equal(['/first'])
        expect(vm.loading).to.equal(false)
      })
    })
  })

  it('drops pending suggestions when the input is cleared', () => {
    let resolve
    const query = cy.stub().returns(new Promise((res) => (resolve = res)))

    cy.mount(Url, {
      props: { config: {} },
      global: { mocks: { $apollo: { query } }, plugins: [allowed] }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm

      vm.search('home')
      expect(vm.loading).to.equal(true)

      vm.search('')
      expect(vm.loading).to.equal(false)

      resolve({ data: { pages: { data: [{ path: 'home' }] } } })

      return new Promise((res) => setTimeout(res, 0)).then(() => {
        expect(vm.pages).to.deep.equal([])
        expect(vm.loading).to.equal(false)
      })
    })
  })

  it('accepts mixed case, localhost and IPv4 hosts with ports', () => {
    cy.mount(Url, { props: { config: {} } }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm
      expect(vm.check('https://Example.com/')).to.equal(true)
      expect(vm.check('HTTPS://EXAMPLE.COM/Path')).to.equal(true)
      expect(vm.check('http://localhost:8000/x')).to.equal(true)
      expect(vm.check('http://127.0.0.1/')).to.equal(true)
      expect(vm.check('http://192.168.0.1:8080')).to.equal(true)
    })
  })

  it('keeps accepting relative URLs and anchors', () => {
    cy.mount(Url, { props: { config: {} } }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm
      expect(vm.check('/internal/page')).to.equal(true)
      expect(vm.check('#top')).to.equal(true)
      expect(vm.check('?page=2')).to.equal(true)
      expect(vm.check('http://exa mple.com')).to.equal(false)
      expect(vm.check('ftp://example.com')).to.equal(false)
    })
  })

  it('accepts schemes configured in upper case', () => {
    cy.mount(Url, { props: { config: { allowed: ['HTTPS'] } } }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm
      expect(vm.check('https://example.com')).to.equal(true)
      expect(vm.check('http://example.com')).to.equal(false)
    })
    cy.mount(Url, { props: { config: { allowed: ['HTTPS'], absolute: true } } }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Url).vm
      expect(vm.check('https://example.com')).to.equal(true)
      expect(vm.check('http://example.com')).to.equal(false)
    })
  })

  it('searches pages for a set value only after typing', () => {
    const query = cy.stub().resolves({ data: { pages: { data: [] } } }).as('query')

    cy.mount(Url, {
      props: { modelValue: '/home', config: {} },
      global: { mocks: { $apollo: { query } }, plugins: [allowed] }
    }).then(({ wrapper }) => wrapper.setProps({ modelValue: '/about' }))
    cy.wait(REQUEST_DELAY + 100)
    cy.get('@query').should('not.have.been.called')

    cy.get('input[role="combobox"]').type('x')
    cy.get('@query').should('have.been.called')
  })

  it('emits an empty string on clear so the default is not shown again', () => {
    const value = ref('https://changed.com')
    const onUpdate = cy.spy().as('update')
    const Host = {
      render: () => h(Url, {
        modelValue: value.value,
        config: { default: 'https://default.com' },
        'onUpdate:modelValue': (v) => { onUpdate(v); value.value = v },
      })
    }

    cy.mount(Host)
    cy.get('.v-field__clearable .v-icon').click({ force: true })
    cy.get('@update').should('have.been.calledWith', '')
    cy.get('input[role="combobox"]').first().should('have.value', '')
  })

  it('has no clear button when readonly', () => {
    cy.mount(Url, { props: { modelValue: 'https://example.com', config: {}, readonly: true } })
    cy.get('.v-field__clearable').should('not.exist')
  })

  it('only accepts URLs accepted by the server if strict', () => {
    const cases = {
      'example.com:8080/photo': false,
      'user@example.com': false,
      'https://example.com/a b': false,
      'HTTP://example.com': false,
      '/a/../b': false,
      '//example.com': false,
      '/a/%252e%252e/b': false,
      '/shop/item:1234': false,
      'https://example.com:99999/': false,
      '/item:80?a=1': true,
      '/a?b:80': true,
      ['https://example.com/' + 'a'.repeat(30)]: false,
      'https://example.com:8080/a@b': true,
      'www.example.com/a': true,
      '/a?b=c:d': true,
      '#a': true
    }

    Object.entries(cases).forEach(([modelValue, valid]) => {
      cy.mount(Url, { props: { modelValue, config: { max: 40, strict: true } } })
      cy.get('.v-input--error').should(valid ? 'not.exist' : 'exist')
    })
  })
})
