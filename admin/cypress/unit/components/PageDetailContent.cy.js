import PageDetailContent from '../../../js/components/PageDetailContent.vue'
import { reactive } from 'vue'
import { useSchemaStore } from '../../../js/stores'

const stubs = {
  PageDetailContentList: { template: '<div class="content-list-stub" />' },
}

const item = {
  id: '1',
  type: 'page',
  theme: 'cms',
  content: [
    { id: 'c1', type: 'heading', group: 'main', data: { title: 'Hello' } },
  ],
}

function mountContent(props = {}, sections = null) {
  const plugins = []
  if (sections) {
    plugins.push({
      install() {
        const schemas = useSchemaStore()
        schemas.themes = { cms: { types: { page: { sections } } } }
      }
    })
  }
  return cy.mount(PageDetailContent, {
    props: {
      item: { ...item },
      ...props,
    },
    global: { stubs, plugins },
  })
}

describe('PageDetailContent', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('renders the component', () => {
    mountContent()
    cy.get('.v-container').should('exist')
  })

  it('renders the content list stub', () => {
    mountContent()
    cy.get('.content-list-stub').should('exist')
  })

  it('renders single section without tabs', () => {
    mountContent()
    cy.get('.v-tab').should('not.exist')
  })

  it('renders tabs when multiple sections are configured', () => {
    mountContent({}, ['main', 'sidebar'])
    cy.get('.v-tab').should('have.length', 2)
  })

  it('marks the sections changed in the unsaved state of the page', () => {
    const plugins = [{
      install() {
        useSchemaStore().themes = { cms: { types: { page: { sections: ['main', 'sidebar'] } } } }
      }
    }]
    // the mount helper renders the props reactively, changing them updates the component
    const props = reactive({ item: { ...item }, dirty: { content: true, 'content:sidebar': true } })

    cy.mount(PageDetailContent, { props, global: { stubs, plugins } })
    cy.contains('.v-tab', 'sidebar').should('have.class', 'changed')
    cy.contains('.v-tab', 'main').should('not.have.class', 'changed')
    cy.then(() => { props.dirty = {} })
    cy.contains('.v-tab', 'sidebar').should('not.have.class', 'changed')
  })

  it('marks the sections of changed entries', () => {
    const content = [...item.content, { id: 'c2', type: 'text', group: 'sidebar', data: {}, _changed: true }]

    mountContent({ item: { ...item, content } }, ['main', 'sidebar'])
    cy.contains('.v-tab', 'sidebar').should('have.class', 'changed')
    cy.contains('.v-tab', 'main').should('not.have.class', 'changed')
  })

  it('sends the section whose list has been changed', () => {
    const onUpdate = cy.spy().as('update')

    mountContent({ 'onUpdate:content': onUpdate }, ['main', 'sidebar']).then(({ wrapper }) => {
      const entry = { id: 'c2', type: 'text', group: 'sidebar', data: {} }
      wrapper.findComponent(PageDetailContent).vm.contentUpdated('sidebar', [entry])

      expect(onUpdate).to.have.been.calledOnceWith([item.content[0], entry], 'sidebar')
    })
  })
})
