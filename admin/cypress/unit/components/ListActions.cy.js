import { h } from 'vue'
import ListActions from '../../../js/components/ListActions.vue'

function actions(run = cy.stub()) {
  return [
    { key: 'publish', group: 'publish', label: 'Publish', applies: (item) => !item.published, run },
    { key: 'cut', group: 'clip', label: 'Cut', bulk: false, applies: () => true, run },
    { key: 'paste', group: 'clip', slot: true, bulk: false, applies: () => true },
    { key: 'drop', group: 'trash', label: 'Delete', applies: (item) => !item.deleted_at, run },
    { key: 'keep', group: 'trash', label: 'Restore', applies: (item) => !!item.deleted_at, run }
  ]
}

function mountMenu(props, slots = {}) {
  // cy.mount() doesn't pass slots to the component, a host component renders them
  const Host = { render: () => h(ListActions, { activatorClass: 'menu', ...props }, slots) }

  return cy.mount(Host)
}

function texts() {
  return cy.get('.v-overlay--active .action-menu-list .v-btn').then(($btns) => [...$btns].map((el) => el.textContent.trim()))
}

describe('ListActions', () => {
  it('shows the actions applying to the item and runs them with the target', () => {
    const run = cy.stub()
    const target = { data: { id: '1' } }

    mountMenu({ actions: actions(run), item: { id: '1', published: false }, target }, {
      paste: () => h('div', { class: 'paste-slot' }, 'Paste')
    })

    cy.get('.menu').click()
    texts().should('deep.equal', ['Publish', 'Cut', 'Delete'])
    cy.get('.v-overlay--active .paste-slot').should('exist')
    cy.get('.v-overlay--active .v-divider').should('have.length', 2)
    cy.get('.v-overlay--active .action-publish').click()

    cy.then(() => {
      expect(run).to.have.been.calledOnceWith(target)
    })
  })

  it('counts the selected items and runs the bulk actions without item', () => {
    const run = cy.stub()
    const items = [{ published: false }, { published: true, deleted_at: 'x' }]

    mountMenu({ actions: actions(run), items: () => items })

    cy.get('.menu').click()
    texts().should('deep.equal', ['Publish (1)', 'Delete (1)', 'Restore (1)'])
    cy.get('.v-overlay--active .action-keep').click()

    cy.then(() => {
      expect(run).to.have.been.calledOnceWith(null)
    })
  })

  it('shows local actions without applies() and hides the hidden ones', () => {
    const run = cy.stub()
    const item = { id: '1' }
    const local = [
      { key: 'copy', group: 'edit', label: 'Copy', badge: (target) => (target === item ? 2 : null), run },
      { key: 'remove', group: 'edit', label: 'Remove', run },
      { key: 'paste', group: 'add', label: 'Paste', run, hide: true },
      { key: 'insert', group: 'add', label: 'Insert', run }
    ]

    mountMenu({ actions: local, item, title: 'Row actions' })

    cy.get('.menu').click()
    texts().should('deep.equal', ['Copy (2)', 'Remove', 'Insert'])
    cy.get('.v-overlay--active .v-divider').should('have.length', 1)
    cy.contains('.v-overlay--active .v-toolbar-title', 'Row actions').should('exist')
    cy.get('.v-overlay--active .action-insert').click()

    cy.then(() => {
      expect(run).to.have.been.calledOnceWith(item)
    })
  })

  it('shows the actions for always without selected items and the uncounted ones without count', () => {
    const run = cy.stub()
    const local = [
      { key: 'copy', group: 'edit', label: 'Copy', run },
      { key: 'remove', group: 'edit', label: 'Remove', counted: false, run },
      { key: 'paste', group: 'add', label: 'Paste', always: true, badge: () => 3, run }
    ]
    let items = []

    mountMenu({ actions: local, items: () => items })

    cy.get('.menu').click()
    texts().should('deep.equal', ['Paste (3)'])
    cy.get('.v-overlay--active .action-paste').click()
    cy.then(() => {
      expect(run).to.have.been.calledOnceWith(null)
      items = [{ id: '1' }, { id: '2' }]
    })

    cy.get('.menu').click()
    texts().should('deep.equal', ['Copy (2)', 'Remove', 'Paste (3)'])
  })

  it('renders the activator of the slot', () => {
    mountMenu({ actions: actions() }, {
      activator: ({ props, label }) => h('button', { ...props, class: 'own-activator' }, label)
    })

    cy.get('.menu').should('not.exist')
    cy.get('.own-activator').should('contain', 'Actions').click()
    cy.get('.v-overlay--active .action-menu-list').should('exist')
  })

  it('disables the menu without actions', () => {
    mountMenu({ actions: [] })

    cy.get('.menu').should('be.disabled')
  })
})
