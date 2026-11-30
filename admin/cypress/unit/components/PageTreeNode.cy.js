import PageTreeNode from '../../../js/components/PageTreeNode.vue'
import { useTranslationStore, useUserStore } from '../../../js/stores'

function mountNode(node = {}, props = {}, perms = {}) {
  const stat = { children: [], open: false, _checked: false }

  return cy.mount(PageTreeNode, {
    props: {
      node: { id: 'page-1', name: 'Home', path: 'home', status: 1, published: true, ...node },
      stat,
      lang: 'de',
      ...props
    },
    global: {
      plugins: [{
        install() {
          useUserStore().me = { permission: perms }
        }
      }]
    }
  }).then((result) => ({ ...result, stat, vm: result.wrapper.findComponent(PageTreeNode).vm }))
}

describe('PageTreeNode', () => {
  it('renders the page and emits select and toggle', () => {
    const onSelect = cy.spy()
    const onToggle = cy.spy()

    mountNode({ has: true }, { onSelect, onToggle })

    cy.get('.item-title').should('have.text', 'Home')
    cy.get('.item-aux .item-path').should('have.text', '/home')
    cy.get('.item-text').click()
    cy.get('.btn-toggle').should('not.have.class', 'hidden').and('have.attr', 'aria-expanded', 'false').click()
    cy.then(() => {
      expect(onSelect).to.have.been.calledOnce
      expect(onToggle).to.have.been.calledOnce
    })
  })

  it('offers creating or restoring the missing variant', () => {
    const onCreate = cy.spy()

    mountNode({ lang: 'en' }, { missing: true, onCreate }, { 'variant:add': true })
    cy.get('.item-aux').should('not.exist')
    cy.get('.item-content').should('have.class', 'missing')
    cy.get('.btn-create-lang').click()
    cy.then(() => expect(onCreate).to.have.been.calledOnce)

    const onKeep = cy.spy()

    mountNode({ lang: 'en', variant_trashed: true }, { missing: true, onKeep }, { 'variant:keep': true })
    cy.get('.btn-create-lang').should('not.exist')
    cy.get('.btn-keep-lang').click()
    cy.then(() => expect(onKeep).to.have.been.calledOnce)
  })

  it('shows the stale state and no variant buttons in embedded lists', () => {
    mountNode({ lang: 'en' }, { missing: true, stale: true, embed: true }, { 'variant:add': true })
    cy.get('.item-stale').should('exist')
    cy.get('.btn-create-lang').should('not.exist')
  })

  it('describes page access in lock titles', () => {
    mountNode().then(({ vm }) => {
      expect(vm.accessTitle([])).to.equal('Authenticated users')
      expect(vm.accessTitle(['member', 'staff'])).to.equal('Access: member, staff')
      expect(vm.accessTitle(undefined)).to.equal('Restricted')
    })
  })

  it('lists the running translations in the title', () => {
    mountNode().then(({ vm }) => {
      useTranslationStore().batches = [
        { id: 'batch-1', ids: ['page-1'], langs: ['de', 'fr'], total: 2, done: 0, failed: 0 },
        { id: 'batch-2', ids: ['page-1'], langs: ['fr', 'it'], total: 2, done: 0, failed: 0 }
      ]

      expect(vm.translatingLabel({ id: 'page-1' })).to.equal('Translating into DE, FR, IT')
      expect(vm.title({ id: 'page-1', theme: 'cms' })).to.equal('Translating into DE, FR, IT\nTheme: cms')
      expect(vm.title({ id: 'page-2', theme: 'cms' })).to.equal('Theme: cms')
    })
    cy.get('.item-translating').should('exist')
  })
})
