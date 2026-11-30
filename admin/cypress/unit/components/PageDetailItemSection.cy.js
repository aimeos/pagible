import PageDetailItemSection from '../../../js/components/PageDetailItemSection.vue'
import { reactive } from 'vue'
import { close, dialogs, modal } from '../../../js/modal'
import { useMessageStore, useSchemaStore, useSideStore, useUserStore } from '../../../js/stores'

const stubs = {
  Fields: { template: '<div class="fields-stub" />' },
}

const schemas = {
  config: {
    colors: { fields: { primary: { type: 'color', label: 'Primary' } } },
    layout: { fields: { width: { type: 'number', label: 'Width' } } },
  },
}

// page owning the entries, the patches of the section are applied like by the page view
function page(config = {}) {
  return reactive({ id: '1', lang: 'en', config })
}

function mountSection(item, perms = { 'page:save': true }, props = {}, plugins = []) {
  return cy.mount(PageDetailItemSection, {
    props: {
      item,
      section: 'config',
      onPatch: (patch) => Object.assign(item, patch),
      ...props,
    },
    global: {
      stubs,
      provide: { edit: { assets: {}, patch: (entry, values) => Object.assign(entry, values) } },
      plugins: [{ install: () => Object.assign(useSchemaStore(), schemas) }, ...plugins],
    },
  }).then(({ wrapper }) => {
    useUserStore().me = { permission: perms }
    return wrapper.findComponent(PageDetailItemSection).vm
  })
}

describe('PageDetailItemSection', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  afterEach(() => {
    dialogs.filter((entry) => entry.show).forEach((entry) => close(false, entry))
  })

  it('renders the entries of the section with their titles and types', () => {
    mountSection(page({
      colors: { type: 'colors', data: { title: 'Brand colors' }, files: [] },
      layout: { type: 'layout', data: {}, files: [], _changed: true, _error: true },
    }))

    cy.get('.v-expansion-panel').should('have.length', 2)
    cy.get('.v-expansion-panel').eq(0).find('.element-title').should('have.text', 'Brand colors')
    cy.get('.v-expansion-panel').eq(1).should('have.class', 'changed').and('have.class', 'error')
    cy.get('.v-expansion-panel').eq(1).find('.element-type').should('not.be.empty')
    cy.get('.fields-stub').should('have.length', 2)
  })

  it('hides the edit actions without the permission', () => {
    mountSection(page({ colors: { type: 'colors', data: {}, files: [] } }), {})

    cy.get('.v-expansion-panel').should('have.length', 1)
    cy.get('button.btn-remove').should('not.exist')
    cy.get('button.btn-add').should('not.exist')
  })

  it('ignores changes without the permission', () => {
    const onPatch = cy.spy()

    mountSection(page({ colors: { type: 'colors', data: {}, files: [] } }), {}, { onPatch }).then((vm) => {
      const denied = cy.stub(vm.messages, 'denied')

      vm.add({ type: 'layout' })
      vm.update('colors', { data: { primary: '#ffffff' } })
      vm.remove('colors')

      expect(denied).to.have.been.calledThrice
      expect(onPatch).not.to.have.been.called
    })
  })

  it('hides the edit actions without the additional permission', () => {
    mountSection(page({ colors: { type: 'colors', data: {}, files: [] } }), { 'page:save': true }, { permission: 'page:config' })

    cy.get('button.btn-remove').should('not.exist')
    cy.get('button.btn-add').should('not.exist')
  })

  it('translates the type labels of the entries', () => {
    const translate = {
      install(app) {
        app.config.globalProperties.$pgettext = (context, value) =>
          context === 'st' && value === 'colors' ? 'Farben' : value
      },
    }

    mountSection(page({ colors: { type: 'colors', data: {}, files: [] } }), undefined, {}, [translate])
    cy.get('.element-type').should('contain', 'Farben')
    cy.get('.element-title').should('have.text', 'Farben')
  })

  it('shows the edit actions with the additional permission', () => {
    mountSection(page({ colors: { type: 'colors', data: {}, files: [] } }), { 'page:save': true, 'page:config': true }, { permission: 'page:config' })

    cy.get('button.btn-remove').should('exist')
    cy.get('button.btn-add').should('exist')
  })

  it('hides the add button if the section has no schemas', () => {
    mountSection(reactive({ id: '1', meta: {} }), undefined, { section: 'meta' })

    cy.get('.v-expansion-panel').should('not.exist')
    cy.get('button.btn-add').should('not.exist')
  })

  it('adds canonical entries without a group and without changing the item', () => {
    const item = page()
    const onPatch = cy.spy()

    mountSection(item, undefined, { onPatch }).then((vm) => {
      vm.add({ type: 'colors' })

      expect(item.config).to.deep.equal({})
      expect(onPatch.lastCall.args[0]).to.deep.equal({ config: { colors: { type: 'colors', data: {}, files: [] } } })
    })
  })

  it('opens the schema dialog and adds the chosen entry', () => {
    const item = page()

    mountSection(item).then((vm) => {
      cy.get('button.btn-add').click()
      cy.then(() => {
        expect(dialogs.filter((entry) => entry.show)).to.have.length(1)
        expect(modal.show).to.equal(true)
        expect(modal.component.__asyncLoader).to.be.a('function')
        expect(modal.props).to.deep.equal({ elements: false, type: 'config' })
        close({ type: 'colors' })
      })
      cy.wrap(item).its('config.colors').should('deep.equal', { type: 'colors', data: {}, files: [] }).then(() => {
        expect(vm.panel).to.deep.equal(['colors'])
        expect(modal.show).to.equal(false)
      })
      cy.get('.v-expansion-panel').should('have.length', 1)
    })
  })

  it('adds nothing if the schema dialog is dismissed', () => {
    const onPatch = cy.spy().as('patch')

    mountSection(page(), undefined, { onPatch })
    cy.get('button.btn-add').click()
    cy.then(() => {
      expect(modal.show).to.equal(true)
      close(false)
    })
    cy.then(() => expect(modal.show).to.equal(false))
    cy.wait(50).then(() => expect(onPatch).not.to.have.been.called)
    cy.get('.v-expansion-panel').should('not.exist')
  })

  it('shows an error if the chosen entry has already been added', () => {
    const onPatch = cy.spy().as('patch')

    mountSection(page({ colors: { type: 'colors', data: {}, files: [] } }), undefined, { onPatch })
    cy.get('button.btn-add').click()
    cy.then(() => close({ type: 'colors' }))
    cy.wrap(null).should(() => {
      expect(useMessageStore().queue.map((m) => m.text)).to.include('The element has already been added')
    })
    cy.then(() => expect(onPatch).not.to.have.been.called)
  })

  it('removes the entry and closes its panel', () => {
    const item = page({
      colors: { type: 'colors', data: {}, files: [] },
      layout: { type: 'layout', data: {}, files: [] },
    })

    mountSection(item).then((vm) => {
      vm.panel = ['colors', 'layout']
    })
    cy.get('.v-expansion-panel').first().find('button.btn-remove').click()
    cy.then(() => {
      expect(Object.keys(item.config)).to.deep.equal(['layout'])
      expect(Cypress.vueWrapper.findComponent(PageDetailItemSection).vm.panel).to.deep.equal(['layout'])
    })
    cy.get('.v-expansion-panel').should('have.length', 1)
  })

  it('keeps the error state of the remaining entries when removing an entry', () => {
    const item = page({
      colors: { type: 'colors', data: {}, files: [] },
      layout: { type: 'layout', data: {}, files: [] },
    })
    const failed = () => Object.values(item.config).some((el) => el._error)
    const consoleError = cy.spy(console, 'error')

    mountSection(item).then((vm) => {
      vm.error('layout', true)
      vm.remove('colors')
      expect(failed()).to.equal(true)

      vm.remove('layout')
      expect(failed()).to.equal(false)
    })

    // no deferred validation may run (and fail) after removing an entry
    cy.wait(50).then(() => {
      expect(failed()).to.equal(false)
      expect(consoleError).not.to.have.been.calledWithMatch(/validate/)
    })
  })

  it('marks the entry changed by its fields', () => {
    const item = page({ colors: { type: 'colors', data: { primary: '#000000' }, files: [] } })

    mountSection(item).then((vm) => {
      vm.update('colors', { data: { primary: '#ffffff' } })

      expect(item.config.colors).to.deep.equal({ type: 'colors', data: { primary: '#ffffff' }, files: [], _changed: true })
    })
    cy.get('.v-expansion-panel').should('have.class', 'changed')
  })

  it('reports the error state of the entry and opens its panel', () => {
    const item = page({
      colors: { type: 'colors', data: {}, files: [] },
      layout: { type: 'layout', data: {}, files: [] },
    })

    mountSection(item).then((vm) => {
      vm.error('layout', true)
      vm.error('missing', true)

      expect(item.config.layout._error).to.equal(true)
      expect(item.config.colors._error).to.equal(undefined)
      expect(item.config).not.to.have.property('missing')

      vm.showError()
      expect(vm.panel).to.deep.equal(['layout'])
    })
  })

  it('counts the entries in the side panel only while it is visible', () => {
    const item = page({ colors: { type: 'colors', data: {}, files: [] } })

    mountSection(item).then((vm) => {
      vm.store(false)
      vm.add({ type: 'layout' })
    })
    cy.wait(50).then(() => {
      expect(useSideStore().store).to.deep.equal({})

      Cypress.vueWrapper.findComponent(PageDetailItemSection).vm.store(true)
      expect(useSideStore().store.type).to.deep.equal({ colors: 1, layout: 1 })

      Cypress.vueWrapper.findComponent(PageDetailItemSection).vm.remove('colors')
    })
    // the counts follow the changes while visible
    cy.wrap(null).should(() => expect(useSideStore().store.type).to.deep.equal({ layout: 1 }))
    cy.then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetailItemSection).vm
      vm.store(false)
      vm.add({ type: 'colors' })
    })
    cy.wait(50).then(() => expect(useSideStore().store.type).to.deep.equal({ layout: 1 }))
  })
})
