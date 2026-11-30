import { h } from 'vue'
import ListItemContent from '../../../js/components/ListItemContent.vue'

function mountContent(item, onSelect = cy.stub()) {
  // cy.mount() doesn't pass slots to the component, a host component renders them
  const Host = {
    render: () => h(ListItemContent, { item, title: 'Details', onSelect }, {
      head: () => h('i', { class: 'head-icon' }),
      default: () => h('div', { class: 'item-type item-subtitle' }, 'cms text')
    })
  }

  return cy.mount(Host)
}

describe('ListItemContent', () => {
  it('shows the item and emits select with it', () => {
    const item = { id: '1', lang: 'en', name: 'Intro', editor: 'editor@example.com', publish_at: '2026-12-01 10:00:00', updated_at: '2026-11-20 10:00:00' }
    const onSelect = cy.stub()

    mountContent(item, onSelect)

    cy.get('.item-content').should('have.attr', 'title', 'Details').and('not.have.class', 'trashed')
    cy.get('.item-head .item-lang').should('have.text', 'en')
    cy.get('.item-head .publish-at').should('exist')
    cy.get('.item-head .head-icon').should('exist')
    cy.get('.item-title').should('have.text', 'Intro')
    cy.get('.item-text .item-type').should('have.text', 'cms text')
    cy.get('.item-editor').should('have.text', 'editor@example.com')
    cy.get('.item-modified').invoke('text').should('not.be.empty')

    cy.get('.item-content').click()
    cy.then(() => expect(onSelect).to.have.been.calledOnceWith(item))
  })

  it('marks trashed items and names new ones', () => {
    mountContent({ id: '2', name: '', deleted_at: '2026-11-20 10:00:00' })

    cy.get('.item-content').should('have.class', 'trashed')
    cy.get('.item-lang').should('not.exist')
    cy.get('.publish-at').should('not.exist')
    cy.get('.item-title').should('have.text', 'New')
  })
})
