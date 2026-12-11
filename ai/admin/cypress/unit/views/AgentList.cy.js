import AgentList from '../../../src/views/AgentList.vue'
import pluginUi from '@/plugin'
import '@/assets/base.css'

const server = { enabled: true, actions: ['save', 'run', 'drop'], events: ['published', 'saved'], editor: 'AI draft' }

function fixture(data = {}) {
  return {
    id: 'a1', status: true, name: 'SEO check', prompt: 'Add missing meta descriptions',
    schedule: '0 6 * * 1', events: [], next_run_at: null,
    last_run_at: null, last_status: null, editor: 'editor@example.com', busy: false,
    ...data
  }
}

function mount(apollo) {
  const messages = { add: cy.stub(), error: cy.stub() }
  const confirm = { ask: cy.stub().resolves(true), purge: cy.stub().resolves(true) }

  cy.mount(AgentList, { global: { plugins: [pluginUi], provide: { apollo, confirm, messages, pluginAside: null } } })

  return { messages, confirm }
}

describe('AgentList', () => {
  it('shows the agents and the server status', () => {
    const query = cy.stub().resolves({
      data: { cmsAgents: [fixture({ busy: true })], cmsAgentServer: { ...server, enabled: false } }
    })

    mount({ query })

    cy.get('.agent-server').should('contain', 'Agents are disabled by the server configuration')
    cy.get('[role="listitem"] .item-title').should('have.text', 'SEO check')
    cy.get('[role="listitem"] .agent-busy').should('contain', 'Running')
    cy.get('[role="listitem"]').should('contain', '0 6 * * 1')
  })

  it('updates the list while agents are running and keeps the selection', () => {
    cy.clock(Date.now(), ['setInterval'])

    const query = cy.stub()
    query.onFirstCall().resolves({ data: { cmsAgents: [fixture({ busy: true }), fixture({ id: 'a2', name: 'Other' })], cmsAgentServer: server } })
    query.resolves({ data: { cmsAgents: [fixture({ last_status: 'done' }), fixture({ id: 'a2', name: 'Other' })], cmsAgentServer: server } })

    mount({ query })

    cy.get('[role="listitem"] .agent-busy').should('exist')
    cy.get('[role="listitem"] .v-checkbox-btn input').first().check()

    cy.tick(15000)

    cy.get('[role="listitem"] .agent-busy').should('not.exist')
    cy.get('[role="listitem"] .agent-last-status').should('contain', 'Done')
    cy.get('[role="listitem"] .v-checkbox-btn input').first().should('be.checked')
    cy.get('.loading').should('not.exist')

    // no further updates without running agents
    cy.tick(15000).then(() => expect(query).to.have.been.calledTwice)
  })

  it('hides the actions the user is not allowed to perform', () => {
    const query = cy.stub().resolves({
      data: { cmsAgents: [fixture()], cmsAgentServer: { ...server, actions: [] } }
    })

    mount({ query })

    cy.get('[role="listitem"] .item-title').should('exist')
    cy.get('.btn-add').should('not.exist')
    cy.get('[role="listitem"] .v-checkbox-btn').should('not.exist')

    cy.get('[role="listitem"] .item-content').click()
    cy.get('.v-dialog:visible .agent-name input').should('be.disabled')
    cy.get('.v-dialog:visible .btn-save').should('not.exist')
    cy.get('.v-dialog:visible .btn-run').should('be.disabled')
  })

  it('adds an agent', () => {
    // component tests don't center dialogs, so their top edge is at half the viewport height
    cy.viewport(1280, 2400)

    const query = cy.stub().resolves({ data: { cmsAgents: [], cmsAgentServer: server } })
    const mutate = cy.stub().resolves({ data: { addAgent: fixture({ id: 'new', name: 'News', schedule: null }) } })

    mount({ query, mutate })

    cy.get('.btn-add').first().click()
    cy.contains('.v-dialog:visible .v-toolbar-title', 'Add agent').should('exist')
    cy.get('.v-dialog:visible .btn-save').should('be.disabled')

    cy.get('.v-dialog:visible .agent-name input').type('News')
    cy.get('.v-dialog:visible .agent-prompt textarea').first().type('Summarize the changes')
    cy.get('.v-dialog:visible .agent-schedule input[type="text"]').type('0 6 *').blur()
    cy.contains('.v-dialog:visible .v-messages', 'Invalid schedule').should('exist')
    cy.get('.v-dialog:visible .btn-save').should('be.disabled')

    cy.get('.v-dialog:visible .agent-schedule input[type="text"]').clear()
    cy.get('.v-dialog:visible .agent-status').should('contain', 'Inactive')
    cy.get('.v-dialog:visible .agent-status .v-field').click()
    cy.contains('.v-overlay--active .v-list-item-title', /^Active$/).click()
    cy.get('.v-dialog:visible .btn-save').should('not.be.disabled').click()

    cy.wrap(mutate).should('have.been.calledOnce').then(() => {
      expect(mutate.firstCall.args[0].variables.input).to.deep.equal({
        name: 'News', prompt: 'Summarize the changes', status: true,
        schedule: null, events: []
      })
    })
    cy.get('.v-dialog.v-overlay--active').should('not.exist')
    cy.get('[role="listitem"] .item-title').should('have.text', 'News')
    cy.get('[role="listitem"]').should('contain', 'Manual runs only')
  })

  it('selects a schedule shortcut', () => {
    cy.viewport(1280, 2400)

    const query = cy.stub().resolves({ data: { cmsAgents: [], cmsAgentServer: server } })
    const mutate = cy.stub().resolves({ data: { addAgent: fixture({ id: 'new', name: 'News', schedule: '@daily' }) } })

    mount({ query, mutate })

    cy.get('.btn-add').first().click()
    cy.get('.v-dialog:visible .agent-name input').type('News')
    cy.get('.v-dialog:visible .agent-prompt textarea').first().type('Summarize the changes')
    cy.get('.v-dialog:visible .agent-schedule .v-field').click()
    cy.contains('.v-overlay--active .v-list-item', 'Daily at midnight').click()
    cy.get('.v-dialog:visible .btn-save').should('not.be.disabled').click()

    cy.wrap(mutate).should('have.been.calledOnce').then(() => {
      expect(mutate.firstCall.args[0].variables.input).to.include({ schedule: '@daily' })
    })
  })

  it('starts an agent and shows its runs', () => {
    cy.viewport(1280, 2400)

    const query = cy.stub()
    query.withArgs(Cypress.sinon.match.has('variables')).resolves({
      data: {
        cmsAgentRuns: [{
          // JSON scalars are sent as strings
          id: 'r1', status: 'failed', trigger: 'manual', items: JSON.stringify([{ type: 'page', id: 'p1', path: 'home', action: 'saved' }]),
          skipped: 2, output: 'Line 1\n**Line 2**', steps: JSON.stringify([{ name: 'search-pages' }, { name: 'save-page' }]), error: 'Timeout',
          usage: JSON.stringify({ total: 1200, prompt: 1000, completion: 200 }), created_at: '2026-12-07T10:00:00Z', finished_at: '2026-12-07T10:01:05Z',
          changes: JSON.stringify([{ type: 'element', id: 'e1', path: 'Footer', action: 'saved' }]), restricted: false
        }, {
          id: 'r0', status: 'done', trigger: 'schedule', items: null, skipped: 0, output: 'Older run\n'.repeat(20), steps: null, error: null,
          usage: null, created_at: '2026-12-06T10:00:00Z', finished_at: '2026-12-06T10:00:30Z', changes: null, restricted: false
        }, {
          id: 'rx', status: 'done', trigger: 'event', items: null, skipped: 0, output: null, steps: null, error: null,
          usage: null, created_at: '2026-12-06T09:00:00Z', finished_at: '2026-12-06T09:00:10Z', changes: null, restricted: true
        }]
      }
    })
    query.resolves({ data: { cmsAgents: [fixture()], cmsAgentServer: server } })
    const mutate = cy.stub().resolves({ data: { runAgent: { id: 'r2', status: 'running' } } })

    const { messages } = mount({ query, mutate })

    cy.get('[role="listitem"] .item-content').click()
    cy.get('.v-dialog:visible .agent-name input').should('have.value', 'SEO check')
    cy.get('.v-dialog:visible .agent-owner').should('contain', 'editor@example.com')

    cy.get('.v-dialog:visible .tab-runs').click()
    // the newest run is expanded, the older one shows its summary only
    cy.get('.v-dialog:visible .agent-run').should('have.length', 3)
    // runs are grouped by the day they started
    cy.get('.v-dialog:visible .run-day').should('have.length', 2)
    cy.get('.v-dialog:visible .run-day').last().find('.agent-run').should('have.length', 2)
    cy.get('.v-dialog:visible .agent-run').first().within(() => {
      cy.get('.run-status').should('contain', 'Failed')
      cy.get('.run-trigger').should('contain', 'Started manually')
      cy.get('.run-date').should('have.attr', 'title').and('not.be.empty')
      cy.get('.run-duration').should('contain', '1m 5s')
      cy.get('.run-usage').should('contain', '1200 (1000 input, 200 output)')
      cy.get('.run-changes .run-item').should('contain', 'Element').and('contain', 'saved')
      cy.get('.run-changes .run-item-link').should('contain', 'Footer')
      cy.get('.btn-output').should('not.exist')
      cy.root().should('have.attr', 'open')
      cy.get('.run-error').should('contain', 'Timeout')
      cy.get('.run-output strong').should('contain', 'Line 2')
      cy.get('.run-steps .v-chip').should('have.length', 2).last().should('contain', 'save-page')
      cy.get('.run-item').should('contain', 'Page').and('contain', 'saved')
      cy.get('.run-item-link').should('contain', 'home')
      cy.get('.run-items').should('contain', '2 more changes')
    })
    cy.get('.v-dialog:visible .agent-run').eq(1).within(() => {
      cy.get('.run-duration').should('contain', '30s')
      cy.get('.run-details').should('not.exist')
      cy.get('.run-summary').click()
      // long outputs are shortened until expanded
      cy.get('.run-output').should('contain', 'Older run').and('have.class', 'faded')
      cy.get('.btn-output').should('contain', 'Show more').click()
      cy.get('.run-output').should('not.have.class', 'clamped').and('not.have.class', 'faded')
      cy.get('.btn-output').should('contain', 'Show less')
      cy.get('.run-summary').click()
      cy.get('.run-details').should('not.exist')
    })
    // runs with hidden details can't be expanded
    cy.get('.v-dialog:visible .agent-run').last().should('have.class', 'run-restricted').within(() => {
      cy.get('.run-status').should('contain', 'Done')
      cy.get('.run-note').should('contain', 'Only the editor the agent acted as')
      cy.get('.run-summary').should('not.exist')
    })
    // fewer runs than requested, there are no more
    cy.get('.v-dialog:visible .btn-more').should('not.exist')
    cy.get('.v-dialog:visible .run-drafts').should('contain', 'Review agent drafts')
    cy.get('.v-dialog:visible .run-drafts .btn-drafts-page').should('contain', 'Pages')
    cy.get('.v-dialog:visible .run-drafts .btn-drafts-file').should('contain', 'Files')

    cy.get('.v-dialog:visible .btn-run').click()
    cy.wrap(mutate).should('have.been.calledOnce').then(() => {
      expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: 'a1' })
      expect(messages.add).to.have.been.calledWith('Agent started', 'success')
    })
    cy.get('.v-dialog:visible .btn-run').should('be.disabled')
  })

  it('shows the result of agents finished at once', () => {
    cy.viewport(1280, 2400)

    const query = cy.stub().resolves({ data: { cmsAgents: [fixture()], cmsAgentServer: server } })
    const mutate = cy.stub()
    mutate.onFirstCall().resolves({ data: { runAgent: { id: 'r1', status: 'failed', error: 'Timeout', created_at: '2026-12-07T10:00:00Z' } } })
    mutate.onSecondCall().resolves({ data: { runAgent: { id: 'r2', status: 'done', error: null, created_at: '2026-12-07T10:00:00Z' } } })

    const { messages } = mount({ query, mutate })

    cy.get('[role="listitem"] .item-content').click()
    cy.get('.v-dialog:visible .btn-run').click()
    cy.wrap(mutate).should('have.been.calledOnce').then(() => {
      expect(messages.add).to.have.been.calledWith('Timeout', 'error')
      expect(messages.add).not.to.have.been.calledWith('Agent started')
    })

    // finished runs don't block the next one
    cy.get('.v-dialog:visible .btn-run').should('not.be.disabled').click()
    cy.wrap(mutate).should('have.been.calledTwice').then(() => {
      expect(messages.add).to.have.been.calledWith('Agent finished', 'success')
      expect(messages.add).not.to.have.been.calledWith('Agent started')
    })
    cy.get('.v-dialog:visible .btn-run').should('not.be.disabled')
    cy.get('[role="listitem"] .agent-busy').should('not.exist')
  })

  it('deletes the selected agents', () => {
    const query = cy.stub().resolves({
      data: { cmsAgents: [fixture(), fixture({ id: 'a2', name: 'Other' })], cmsAgentServer: server }
    })
    const mutate = cy.stub().resolves({ data: { dropAgent: 1 } })

    const { confirm } = mount({ query, mutate })

    cy.get('[role="listitem"] .v-checkbox-btn input').first().check()
    cy.get('.header .bulk .v-btn').first().click()
    cy.contains('.v-overlay-container .v-btn', 'Delete (1)').click()

    cy.wrap(mutate).should('have.been.calledOnce').then(() => {
      expect(confirm.purge).to.have.been.calledWith([{ name: 'SEO check', info: '' }])
      expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['a1'] })
    })
    cy.get('[role="listitem"] .item-title').should('have.length', 1).and('have.text', 'Other')
  })
})
