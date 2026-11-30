import { h, ref } from 'vue'
import PageAccess from '../../../js/components/PageAccess.vue'
import { apolloClient } from '../../../js/graphql'
import { useUserStore } from '../../../js/stores'

function mountAccess(access, props = {}, permission = { 'page:access': true }) {
  const query = cy
    .stub()
    .resolves({ data: { access: ['alpha', 'member'] } })
    .as('query')
  const mutate = cy
    .stub()
    .resolves({ data: { setPageAccess: 1 } })
    .as('mutate')
  const input = {
    ids: ['page-1'],
    descendants: 0,
    ...props
  }

  if (access !== undefined) input.access = access

  return cy.mount(PageAccess, {
    props: input,
    global: {
      mocks: {
        $apollo: {
          query,
          mutate
        }
      }
    }
  }).then((result) => {
    useUserStore().me = { permission }
    return result
  })
}

describe('PageAccess', () => {
  beforeEach(() => {
    cy.stub(apolloClient.cache, 'evict').as('evict')
    cy.stub(apolloClient.cache, 'gc').as('gc')
  })

  it('explains cache expiry using high-contrast text', () => {
    mountAccess(null)

    cy.get('.page-access > .hint')
      .first()
      .should('have.text', 'Access changes take effect immediately after cache expiry')
      .and('have.css', 'color', 'rgb(0, 0, 0)')
  })

  it('maps the three access states to one form', () => {
    mountAccess(null).then(({ wrapper }) => {
      expect(wrapper.findComponent(PageAccess).vm.mode).to.equal('public')
    })

    mountAccess([]).then(({ wrapper }) => {
      expect(wrapper.findComponent(PageAccess).vm.mode).to.equal('authenticated')
    })

    mountAccess(['member']).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageAccess).vm
      expect(vm.mode).to.equal('restricted')
      expect(vm.values).to.deep.equal(['member'])
    })
  })

  it('requires bulk users to select an access state', () => {
    mountAccess(undefined)
    cy.get('.btn-apply-access').should('be.disabled')
    cy.contains('.v-radio', 'Public').find('input').check({ force: true })
    cy.get('.btn-apply-access').should('be.enabled')
  })

  it('loads access values when restricted access is selected', () => {
    mountAccess(undefined)
    cy.contains('.v-radio', 'Restricted').find('input').check({ force: true })

    cy.get('@query').should((query) => {
      const request = query.firstCall.args[0]
      const term = request.query.definitions[0].variableDefinitions.find(
        (definition) => definition.variable.name.value === 'term'
      )

      expect(term.type.kind).to.equal('NamedType')
      expect(request.variables).to.deep.equal({ term: '', first: 50 })
    })
  })

  it('searches access values remotely with a bounded query', () => {
    mountAccess(['member']).then(async ({ wrapper }) => {
      await wrapper.findComponent(PageAccess).vm.load('alp')
    })

    cy.get('@query').should((query) => {
      expect(query.lastCall.args[0].variables).to.deep.equal({
        term: 'alp',
        first: 50
      })
    })
  })

  it('ignores the results of older searches', () => {
    mountAccess(null).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageAccess).vm
      let resolveOld

      vm.$apollo.query = cy.stub()
      vm.$apollo.query.onFirstCall().returns(new Promise((resolve) => (resolveOld = resolve)))
      vm.$apollo.query.onSecondCall().resolves({ data: { access: ['admin'] } })

      vm.load('ad')
      const newer = vm.load('admin')

      // the older request never settles, so wait for the queued microtasks only
      return newer.then(() => {
        resolveOld({ data: { access: ['adviser'] } })
        return new Promise(resolve => setTimeout(resolve))
      }).then(() => {
        expect(vm.items).to.deep.equal(['admin'])
        expect(vm.loading).to.equal(false)
      })
    })
  })

  it('loads access values when the access changes to restricted', () => {
    const access = ref(null)
    const query = cy.stub().resolves({ data: { access: ['alpha'] } })

    cy.mount({ render: () => h(PageAccess, { ids: ['page-1'], access: access.value }) }, {
      global: { mocks: { $apollo: { query, mutate: cy.stub() } } }
    }).then(() => {
      expect(query).not.to.have.been.called
      access.value = ['member']
    })

    cy.wrap(query).should('have.been.calledOnce')
  })

  it('sends an explicit public value', () => {
    mountAccess(null).then(async ({ wrapper }) => {
      const component = wrapper.findComponent(PageAccess)
      await component.vm.apply()
      expect(component.emitted('applied')).to.deep.equal([[null, false]])
    })

    cy.get('@mutate').should('have.been.calledOnce')
    cy.get('@mutate')
      .its('firstCall.args.0.variables')
      .should('deep.equal', {
        id: ['page-1'],
        access: null,
        descendants: false
      })
    cy.get('@evict').should((evict) => {
      expect(evict).to.have.been.calledWith({ id: 'ROOT_QUERY', fieldName: 'pages' })
    })
    cy.get('@gc').should('have.been.calledOnce')
  })

  it('denies changing the access without page:access permission', () => {
    mountAccess(null, {}, {}).then(async ({ wrapper }) => {
      const component = wrapper.findComponent(PageAccess)
      const denied = cy.stub(component.vm.messages, 'denied')

      await component.vm.apply()

      expect(denied).to.have.been.calledOnce
      expect(component.emitted('applied')).to.equal(undefined)
    })

    cy.get('@mutate').should('not.have.been.called')
  })

  it('supports descendants only for one selected root', () => {
    mountAccess([], { descendants: 3 }).then(({ wrapper }) => {
      const component = wrapper.findComponent(PageAccess)
      return component.vm.apply(true).then(() => {
        expect(component.emitted('applied')).to.deep.equal([[[], true]])
      })
    })

    cy.get('@mutate').should((mutate) => {
      expect(mutate.firstCall.args[0].variables.descendants).to.equal(true)
    })
    cy.get('@evict').should('have.been.calledWith', { id: 'ROOT_QUERY', fieldName: 'pages' })
  })

  it('disables recursive changes above the page bulk limit', () => {
    mountAccess([], { descendants: 1000 })

    cy.get('.btn-apply-access-recursive').should('be.disabled')
    cy.contains('Page bulk changes are limited to 1,000 pages').should('exist')
    cy.get('.btn-apply-access').should('be.enabled').click()
    cy.get('@mutate').its('firstCall.args.0.variables.descendants').should('equal', false)
  })

  it('allows recursive changes for exactly one thousand affected pages', () => {
    mountAccess([], { descendants: 999 })

    cy.get('.btn-apply-access-recursive').should('be.enabled').and('contain', '(1000)')
    cy.contains('Page bulk changes are limited to 1,000 pages').should('not.exist')
  })

  it('disables selected page changes above the bulk limit', () => {
    mountAccess([], { ids: Array.from({ length: 1001 }, (_, idx) => `page-${idx}`) })

    cy.get('.btn-apply-access').should('be.disabled')
    cy.contains('Page bulk changes are limited to 1,000 pages').should('exist')
  })

  it('hides descendants for multiple selected roots', () => {
    mountAccess([], { ids: ['page-1', 'page-2'], descendants: 3 })
    cy.get('.btn-apply-access-recursive').should('not.exist')
  })

  it('shows no bulk limit hint for multiple roots without a recursive action', () => {
    mountAccess([], { ids: ['page-1', 'page-2'], descendants: 1000 })

    cy.get('.btn-apply-access-recursive').should('not.exist')
    cy.get('.btn-apply-access').should('be.enabled')
    cy.contains('Page bulk changes are limited to 1,000 pages').should('not.exist')
  })
})
