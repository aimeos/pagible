import { h, reactive } from 'vue'
import ChatMessages from '../../../js/components/ChatMessages.vue'
import '../../../js/assets/base.css'

function mountList(state) {
  return cy.mount({
    render: () => h('div', { style: 'display: flex; flex-direction: column; height: 300px' }, [
      h(ChatMessages, { messages: state.messages, busy: state.busy }),
    ]),
  })
}

describe('ChatMessages', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('shows the empty state prompt without messages', () => {
    mountList(reactive({ messages: [], busy: false }))
    cy.contains('.chat-empty', 'What shall I do for you?')
  })

  it('renders the messages as a live log with the busy state', () => {
    const state = reactive({
      messages: [
        { id: 1, role: 'user', content: 'Create a landing page' },
        { id: 2, role: 'assistant', content: 'Done', blocks: ['Done'] },
      ],
      busy: false,
    })

    mountList(state)
    cy.contains('.chat-row.user .chat-text', 'Create a landing page')
    cy.contains('.chat-row.assistant .chat-bubble', 'Done')
    cy.get('.chat-messages')
      .should('have.attr', 'role', 'log')
      .and('have.attr', 'aria-live', 'polite')
      .and('have.attr', 'aria-busy', 'false')
      .then(() => { state.busy = true })
    cy.get('.chat-messages').should('have.attr', 'aria-busy', 'true')
  })

  it('shows the typing indicator until the first chunk and no copy button while streaming', () => {
    const state = reactive({
      messages: [{ id: 1, role: 'assistant', content: '', blocks: [], pending: '', streaming: true }],
      busy: true,
    })

    mountList(state)
    cy.contains('.chat-typing', 'Thinking ...').then(() => {
      Object.assign(state.messages[0], { content: 'Hel', pending: 'Hel' })
    })
    cy.contains('.chat-bubble', 'Hel')
    cy.get('.chat-cursor').should('exist')
    cy.get('.chat-typing').should('not.exist')
    cy.get('.chat-copy').should('not.exist')
  })

  it('copies the cleaned assistant message to the clipboard', () => {
    const writeText = cy.stub().resolves()

    cy.stub(navigator, 'clipboard').value({ writeText })
    mountList(reactive({ messages: [{ id: 1, role: 'assistant', content: '  Done\n\n\n\nNext  ', blocks: ['Done'] }], busy: false }))
    cy.get('.chat-copy').should('have.attr', 'aria-label', 'Copy').click()
    cy.then(() => expect(writeText).to.have.been.calledOnceWith('Done\n\nNext'))
  })

  it('keeps the last message scrolled into view while it grows', () => {
    const state = reactive({
      messages: Array.from({ length: 20 }, (_, i) => ({ id: i, role: 'user', content: `Message ${i}` })),
      busy: false,
    })

    mountList(state)
    cy.contains('.chat-text', 'Message 19').then(() => {
      state.messages.push({ id: 20, role: 'assistant', content: 'Last', blocks: ['Last'] })
    })
    cy.contains('.chat-bubble', 'Last')
    cy.get('.chat-messages').should(($el) => {
      const el = $el[0]
      expect(el.scrollHeight).to.be.above(el.clientHeight)
      expect(el.scrollTop + el.clientHeight).to.be.closeTo(el.scrollHeight, 2)
    })
  })
})
