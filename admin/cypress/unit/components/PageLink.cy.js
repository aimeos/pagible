import { h, ref } from 'vue'
import PageLink from '../../../js/components/PageLink.vue'
import { confirm } from '../../../js/modal'
import { useUserStore } from '../../../js/stores'

const URL = 'http://localhost/cmslink?variant=v-1&signature=abc'

function mountLink(props = {}, permission = { 'page:access': true }) {
  const mutate = cy
    .stub()
    .callsFake(({ mutation }) => {
      const name = mutation.definitions[0].selectionSet.selections[0].name.value
      return Promise.resolve({ data: name === 'addPageLink' ? { addPageLink: URL } : { revokePageLinks: true } })
    })
    .as('mutate')

  return cy
    .mount(PageLink, {
      props: { id: 'page-1', lang: 'en', descendants: 0, ...props },
      global: { mocks: { $apollo: { mutate } } }
    })
    .then((result) => {
      useUserStore().me = { permission }
      return result
    })
}

describe('PageLink', () => {
  it('creates a link for the page variant', () => {
    mountLink()

    cy.get('.link-url').should('not.exist')
    cy.get('.btn-create-link').click()

    cy.get('@mutate').should((mutate) => {
      expect(mutate.firstCall.args[0].variables).to.deep.equal({
        id: 'page-1',
        lang: 'en',
        descendants: false,
        days: null
      })
    })
    cy.get('.link-url input').should('have.value', URL)
  })

  it('includes sub-pages only if the page has some', () => {
    mountLink()
    cy.get('.recursive').should('not.exist')

    mountLink({ descendants: 2 })
    cy.get('.recursive input').check({ force: true })
    cy.get('.page-link .days input').clear().type('3')
    cy.get('.btn-create-link').click()

    cy.get('@mutate').should((mutate) => {
      expect(mutate.firstCall.args[0].variables).to.include({ descendants: true, days: 3 })
    })
  })

  it('clears the link if another page is shown', () => {
    const id = ref('page-1')
    const Host = { render: () => h(PageLink, { id: id.value, lang: 'en' }) }
    const mutate = cy.stub().resolves({ data: { addPageLink: URL } })

    cy.mount(Host, { global: { mocks: { $apollo: { mutate } } } }).then(() => {
      useUserStore().me = { permission: { 'page:access': true } }
    })

    cy.get('.btn-create-link').click()
    cy.get('.link-url').should('exist')

    cy.then(() => (id.value = 'page-2'))
    cy.get('.link-url').should('not.exist')
  })

  it('rejects invalid lifetimes', () => {
    mountLink()

    cy.get('.page-link .days input').clear().type('0')
    cy.get('.btn-create-link').should('be.disabled')
  })

  it('revokes all links after confirmation', () => {
    cy.stub(confirm, 'ask').resolves(true).as('confirm')
    mountLink()

    cy.get('.btn-create-link').click()
    cy.get('.link-url').should('exist')
    cy.get('.btn-revoke-links').click()

    cy.get('@confirm').should('have.been.calledOnce')
    cy.get('@mutate').should('have.been.calledTwice')
    cy.get('.link-url').should('not.exist')
  })

  it('keeps the links if revoking is cancelled', () => {
    cy.stub(confirm, 'ask').resolves(false)
    mountLink()

    cy.get('.btn-revoke-links').click()
    cy.get('@mutate').should('not.have.been.called')
  })
})
