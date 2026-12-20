import { reactive } from 'vue'
import CashierEvents from '../../../src/views/CashierEvents.vue'
import BuiltCashierEvents from '../../../dist/index.js'
import pluginUi from '@/plugin'
import '@/assets/base.css'

// admin message store stub, error() adds the message like the real one
function messageStub() {
  return { add: cy.stub(), error(msg, error) { this.add(msg + ':\n' + error, 'error') } }
}

// returns the messages stub to check the notifications of the view
function mount(component, apollo, pluginAside = null) {
  const messages = messageStub()

  cy.mount(component, { global: { plugins: [pluginUi], provide: { apollo, messages, pluginAside } } })

  return messages
}

// history entry as returned by the server
function fixture(data = {}) {
  return {
    id: '1',
    action: 'grant',
    user_id: '7',
    user: { name: 'Buyer', email: 'buyer@example.com' },
    provider: 'stripe',
    source_id: 'sub_1',
    role: 'frontend.pro',
    quantity: 1,
    reason: '',
    ends_at: '2027-01-20T12:00:00.000000Z',
    occurred_at: '2026-12-20T12:00:00.000000Z',
    ...data
  }
}

// query result of the list
function result(items, lastPage = 1, total = items.length) {
  return { data: { cmsCashierEvents: { data: items, paginatorInfo: { lastPage, total } } } }
}

describe('CashierEvents', () => {
  it('shows the entries and their number', () => {
    const query = cy.stub().resolves(result([
      fixture(),
      fixture({ id: '2', action: 'ignored', reason: 'user', user: null, ends_at: null, quantity: 3 }),
    ], 2, 51))

    mount(CashierEvents, { query })

    cy.wrap(query).should('have.been.calledWithMatch', { variables: { action: null, term: null, page: 1 } })
    cy.get('.total').should('contain', 'Entries: 51')

    cy.get('[role="listitem"]').should('have.length', 2)
    cy.get('[role="listitem"]').first().within(() => {
      cy.get('.item-title').should('contain', 'frontend.pro')
      cy.get('.item-quantity').should('not.exist')
      cy.get('.item-user').should('contain', 'Buyer <buyer@example.com>')
      cy.get('.item-source').should('contain', 'stripe · sub_1')
      cy.get('.item-action').should('contain', 'Granted')
      cy.get('.item-ends').should('contain', `Until: ${new Date('2027-01-20T12:00:00.000000Z').toLocaleString('en')}`)
    })
    cy.get('[role="listitem"]').last().within(() => {
      cy.get('.item-quantity').should('contain', '3 ×')
      cy.get('.item-user').should('contain', 'Deleted user (7)')
      cy.get('.item-reason').should('contain', 'User not found')
      cy.get('.item-ends').should('not.exist')
    })
  })

  it('filters by action and search term from the first page', () => {
    const query = cy.stub().resolves(result([fixture()], 3))
    let register
    const pluginAside = (content, defaults) => (register = reactive({ ...defaults }))

    mount(CashierEvents, { query }, pluginAside)

    cy.get('.v-pagination').contains('2').click()
    cy.wrap(query).should('have.been.calledWithMatch', { variables: { page: 2 } })

    cy.then(() => { register.action = 'revoke' })
    cy.wrap(query).should('have.been.calledWithMatch', { variables: { action: 'revoke', page: 1 } })

    cy.get('.search input').type(' buyer@example.com ')
    cy.wrap(query).should('have.been.calledWithMatch', { variables: { action: 'revoke', term: 'buyer@example.com', page: 1 } })
  })

  it('shows a load error with retry', () => {
    const query = cy.stub()
    query.onFirstCall().rejects(new Error('offline'))
    query.resolves(result([]))

    const messages = mount(CashierEvents, { query })

    cy.wrap(messages.add).should('have.been.calledWith', 'Error fetching purchases:\nError: offline', 'error')
    cy.get('.load-error .btn-retry').click()
    cy.wrap(query).should('have.been.calledTwice')
    cy.contains('No entries found').should('exist')
  })

  it('ignores responses after leaving the page', async () => {
    let resolve
    const state = {
      $pgettext: (context, value) => value,
      apollo: { query: () => new Promise((done) => (resolve = done)) },
      messages: messageStub(),
      filter: { action: null },
      items: [],
      loadSeq: 0,
      page: 1,
      term: '',
      timer: null,
    }

    const loading = CashierEvents.methods.load.call(state)
    CashierEvents.beforeUnmount.call(state)
    resolve(result([fixture()]))
    await loading

    expect(state.items).to.deep.equal([])
  })

  it('builds a mountable plugin', () => {
    mount(BuiltCashierEvents, { query: cy.stub().resolves(result([fixture()])) })

    cy.get('[role="listitem"]').should('have.length', 1)
  })
})
