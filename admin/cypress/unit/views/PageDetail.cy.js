import { h, reactive, toRaw } from 'vue'
import { apolloClient } from '../../../js/graphql'
import { CHANGED, emit, on } from '../../../js/echo'
import FileField from '../../../js/fields/File.vue'
import PageDetail from '../../../js/views/PageDetail.vue'
import { sections } from '../../../js/history'
import { dismiss, modal } from '../../../js/modal'
import { useChatStore, useMessageStore, usePluginStore, useSchemaStore, useTranslationStore, useUserStore } from '../../../js/stores'
import '../../../js/assets/base.css'

const stubs = {
  AsideMeta: { template: '<div class="aside-meta-stub" />' },
  AsideCount: { template: '<div class="aside-count-stub" />' },
  // adds and removes content entries by the edit context like the real sidebar
  FieldsAside: {
    props: { actions: Boolean, entry: Object, previewSize: String, saveCount: Number },
    emits: ['edit', 'update:previewSize'],
    inject: ['edit'],
    render() {
      const add = (pos) => this.$emit('edit', this.edit.insert({ type: 'text' }, this.entry, pos, this.entry.group))
      const remove = () => this.edit.remove(this.entry) && this.$emit('edit', null)

      return h('div', { class: 'fields-aside-stub' }, [
        ...(this.actions ? [
          h('button', { class: 'btn-add-before', onClick: () => add(0) }),
          h('button', { class: 'btn-add-after', onClick: () => add(1) }),
          h('button', { class: 'btn-remove', onClick: remove }),
        ] : []),
        h('button', { class: 'btn-responsive', onClick: () => this.$emit('update:previewSize', 'tablet') }),
      ])
    },
  },
  PageDetailItem: { template: '<div class="page-detail-item-stub" />' },
  PageDetailEditor: {
    props: { asideVisible: Boolean, previewSize: String },
    emits: ['edit'],
    inject: ['edit'],
    methods: { reload() {} },
    render() {
      return h('button', {
        class: 'page-detail-editor-stub',
        'data-aside-visible': this.asideVisible,
        'data-preview-size': this.previewSize,
        onClick: () => this.edit.change('content'),
      }, 'Close changed element')
    },
  },
  PageDetailContent: {
    template: '<div class="page-detail-content-stub" />',
  },
}

const baseItem = {
  id: '1',
  name: 'Test Page',
  title: 'Test Title',
  path: '/test',
  lang: 'en',
  status: 1,
  cache: 5,
  domain: '',
  tag: '',
  to: '',
  type: '',
  theme: '',
  content: [],
  config: {},
  meta: {},
  published: false,
}

// plugin sub-panels, one restricted by its own permission
const subpanels = {
  metrics: { label: 'Metrics', permission: 'page:metrics', component: { template: '<div />' } },
  settings: { label: 'Settings', component: { template: '<div />' } },
}

function mountDetail(perms = {}, item = {}, apollo = {}, page = {}, components = null) {
  return cy.mount(PageDetail, {
    props: { initial: reactive({ ...baseItem, ...item }) },
    global: {
      // the real sidebar is used with the passed field components
      stubs: components ? (({ FieldsAside, ...rest }) => rest)(stubs) : stubs,
      mocks: {
        $apollo: {
          query: () => Promise.resolve({ data: {} }),
          mutate: () => Promise.resolve({ data: {} }),
          cache: { evict() {}, gc() {} },
          ...apollo,
        },
      },
      plugins: [{
        install(app) {
          for (const name in components) app.component(name, components[name])
          const user = useUserStore()
          user.me = { permission: perms }
          usePluginStore().subpanels = { page }
        }
      }],
    },
  })
}

describe('PageDetail', () => {
  it('matches saved page history and retains historical dependencies when applying selected content', () => {
    mountDetail().then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      const { id, published, ...data } = baseItem
      expect(sections({ ...data, scheduled: 0, editor: 'Another editor' }, vm.historyCurrent().data)).to.deep.equal({})

      const file = { id: 'old-file', path: 'old.jpg', previews: {} }
      const element = { id: 'old-element', type: 'text', name: 'Shared campaign', data: '{"text":"Saved element"}', files: [] }
      vm.apply({ content: [{ type: 'reference', refid: element.id }] }, { files: { [file.id]: file }, elements: [element] })
      expect(vm.elements[element.id].data.text).to.equal('Saved element')
      expect(vm.assets[file.id]).to.deep.equal(file)
      expect(vm.item.content[0].refid).to.equal(element.id)
      expect(vm.historyCurrent().elements.map(element => element.name)).to.deep.equal(['Shared campaign'])
    })
  })

  it('uses the variant language for versions without a language in their data', () => {
    mountDetail({}, { lang: null }).then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm

      vm.load({ lang: 'en', variants: [], latest: { data: '{"name":"Home"}', aux: '{}' } })
      expect(vm.item.lang).to.equal('en')

      vm.load({ lang: 'de', variants: [], latest: { data: '{"name":"Home","lang":"fr"}', aux: '{}' } })
      expect(vm.item.lang).to.equal('fr')
    })
  })

  it('only fetches the shared elements, files and access rules the user may see', () => {
    const latest = { id: 'v1', data: '{"name":"Home","lang":"en"}', aux: '{"content":[{"id":"c1","type":"reference","refid":"e1"}]}' }
    const query = Cypress.sinon.stub().resolves({ data: { page: { id: '1', lang: 'en', variants: [], latest } } })

    mountDetail({ 'page:view': true, 'file:view': true }, {}, { query })
    cy.wrap(null).should(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      expect(query.firstCall.args[0].variables).to.include({ access: false, elements: false, files: true })
      expect(vm.item.name).to.equal('Home')
      expect(vm.item.latestId).to.equal('v1')
      expect(vm.item.content[0].refid).to.equal('e1')
    })

    // the reference itself is shown in the sidebar if its shared element isn't available
    cy.then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      vm.editElement(vm.item.content[0])
    })
    cy.get('.fields-aside-stub').should('exist')
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent('.fields-aside-stub')
      expect(aside.vm.$attrs.element).to.include({ refid: 'e1' })
    })
  })

  it('saves pages with required files the user may not see', () => {
    const file = { id: 'f1', type: 'file' }
    const latest = { id: 'v1', data: '{"name":"Home","lang":"en"}', aux: JSON.stringify({ content: [{ id: 'c1', type: 'image', group: 'main', data: { file } }] }) }
    const query = cy.stub().resolves({ data: { page: { id: '1', lang: 'en', variants: [], latest } } })
    const mutate = cy.stub().resolves({ data: { savePage: { latest: { id: 'v2', published: false, created_at: '2026-12-26T12:00:00Z' } } } })

    // the real sidebar with the real file field
    mountDetail({ 'page:view': true, 'page:save': true }, {}, { query, mutate }, {}, { Image: FileField })
    cy.wrap(null).should(() => expect(Cypress.vueWrapper.findComponent(PageDetail).vm.item.latestId).to.equal('v1'))
    cy.then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm

      useSchemaStore().content = { image: { fields: { file: { type: 'image', required: true } } } }
      vm.editElement(vm.item.content[0])
    })
    cy.get('.file-field .file-preview').should('be.disabled')
    cy.then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm

      expect(vm.hasError).not.to.equal(true)
      vm.item.title = 'Changed'
      vm.markChanged('page')
      return vm.save(true)
    }).then(() => {
      expect(mutate).to.have.been.calledOnce
      const [entry] = JSON.parse(mutate.firstCall.args[0].variables.input.content)
      expect(entry.data.file).to.deep.equal(file)
    })
  })

  it('mounts history on demand and finishes saving without a reset method', () => {
    const latest = { id: 'saved-version', published: false, created_at: '2026-09-09T12:00:00Z' }
    mountDetail({ 'page:save': true }, {}, { mutate: () => Promise.resolve({ data: { savePage: { latest } } }) })
    cy.then(() => expect(modal.show).to.equal(false))
    cy.get('button.btn-history').click()
    cy.then(() => expect(modal.props.current.data.name).to.equal('Test Page'))
    cy.then(async () => {
      const wrapper = Cypress.vueWrapper.findComponent(PageDetail)
      const vm = wrapper.vm
      vm.item.title = 'Edited title'
      await wrapper.setData({ dirty: { page: true } })
      const mutate = cy.spy(vm.$apollo, 'mutate')
      const messages = cy.spy(vm.messages, 'add')
      expect(vm.hasChanged).to.equal(true)
      expect(await vm.save()).to.equal(true)
      expect(mutate).to.have.been.calledOnce
      expect(vm.hasChanged).to.equal(false)
      expect(vm.item.latestId).to.equal(latest.id)
      expect(vm.item.updated_at).to.equal(latest.created_at)
      expect(messages).to.have.been.calledWith('Page saved successfully', 'success')
    })
  })

  it('renders the app bar', () => {
    mountDetail()
    cy.get('.v-app-bar').should('exist')
  })

  it('shows "Page: <name>" in the title', () => {
    mountDetail({}, { name: 'About Us' })
    cy.get('.v-app-bar-title').should('contain', 'Page').and('contain', 'About Us')
  })

  it('renders the back button', () => {
    mountDetail()
    cy.get('button.btn-back').should('exist')
  })

  it('renders Editor, Content, and Page tabs', () => {
    mountDetail()
    cy.contains('.v-tab', 'Editor').should('exist')
    cy.contains('.v-tab', 'Content').should('exist')
    cy.contains('.v-tab', 'Page').should('exist')
  })

  it('uses the drawer active state for the selected detail tab', () => {
    mountDetail()
    cy.contains('.detail-tabs .v-tab', 'Editor')
      .should('have.class', 'v-tab--selected')
      .and('have.css', 'box-shadow')
      .and('include', 'inset')
    cy.get('.detail-tabs .v-tab__slider').should('not.exist')
  })

  it('shows plugin sub-panels when the user has their permission', () => {
    mountDetail({ 'page:metrics': true }, {}, {}, subpanels)
    cy.contains('.v-tab', 'Metrics').should('exist')
    cy.contains('.v-tab', 'Settings').should('exist')
  })

  it('orders plugin sub-panels between the built-in tabs by position', () => {
    mountDetail({ 'page:metrics': true }, {}, {}, {
      last: { label: 'Last', component: { template: '<div />' } },
      first: { label: 'First', position: 0, component: { template: '<div />' } },
      between: { label: 'Between', position: 250, component: { template: '<div />' } },
      same: { label: 'Same', position: 200, component: { template: '<div />' } },
    })
    cy.get('.detail-tabs .v-tab').then((tabs) => {
      expect([...tabs].map((tab) => tab.innerText.trim())).to.deep.equal(['First', 'Editor', 'Content', 'Same', 'Between', 'Page', 'Last'])
    })
  })

  it('hides plugin sub-panels without their permission', () => {
    mountDetail({}, {}, {}, subpanels)
    cy.contains('.v-tab', 'Metrics').should('not.exist')
    cy.contains('.v-tab', 'Settings').should('exist')
  })

  it('disables save button without page:save permission', () => {
    mountDetail({})
    cy.get('.menu-save').should('be.disabled')
  })

  it('disables save button when nothing has changed', () => {
    mountDetail({ 'page:save': true })
    cy.get('.menu-save').should('be.disabled')
  })

  it('enables the save button when the edit context reports an unsaved content change', () => {
    mountDetail({ 'page:save': true })
    cy.get('.menu-save').should('be.disabled')
    cy.get('.page-detail-editor-stub').click()
    cy.get('.menu-save').should('not.be.disabled')
  })

  it('closes the element editor on Esc only while it is open', () => {
    const element = { id: 'element-1', type: 'heading', data: { title: 'Selected' } }

    mountDetail().then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      vm.editElement(element)

      expect(vm.escape()).to.equal(true)
      expect(vm.drawer.aside).to.equal(false)
      expect(vm.escape()).to.equal(false)
    })
  })

  it('shows the selected content element in the editor sidebar', () => {
    const element = { id: 'element-1', type: 'heading', data: { title: 'Selected' } }

    mountDetail().then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      vm.editElement(element)

      expect(vm.editorElement).to.equal(element)
      expect(vm.aside).to.equal('editor')
      expect(vm.drawer.aside).to.equal(true)
    })

    cy.get('.fields-aside-stub').should('exist')
    cy.get('.page-detail-editor-stub').should('have.attr', 'data-aside-visible', 'true')
    cy.contains('.detail-tabs .v-tab', 'Content').click()
    cy.get('.fields-aside-stub').should('not.exist')
    cy.get('.page-detail-editor-stub').should('have.attr', 'data-aside-visible', 'false')
    cy.get('.aside-count-stub').should('exist')
    cy.contains('.detail-tabs .v-tab', 'Editor').click()
    cy.get('.fields-aside-stub').should('exist')
  })

  it('adds and removes content entries from the sidebar by the edit context', () => {
    const content = [
      { id: 'a', type: 'heading', group: 'main', data: { title: 'First' } },
      { id: 'b', type: 'text', group: 'footer', data: { text: 'Last' } },
    ]
    let vm

    mountDetail({ 'page:save': true }, { content }).then(() => {
      vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      cy.stub(vm, 'save').resolves(true).as('save')
      vm.editElement(vm.item.content[1], true)
      expect(vm.editorActions).to.equal(true)
    })

    cy.get('.fields-aside-stub .btn-add-before').click()
    cy.then(() => {
      expect(vm.item.content.map((el) => el.id).filter((id) => id.length === 1)).to.deep.equal(['a', 'b'])
      expect(vm.item.content[1]).to.include({ type: 'text', group: 'footer' })
      expect(vm.editorElement).to.equal(vm.item.content[1])
      expect(vm.dirty.content).to.equal(true)
    })

    cy.get('.fields-aside-stub .btn-add-after').click()
    cy.then(() => {
      expect(vm.item.content).to.have.length(4)
      expect(vm.editorElement).to.equal(vm.item.content[2])
    })

    cy.get('.fields-aside-stub .btn-remove').click()
    cy.then(() => {
      expect(vm.item.content).to.have.length(3)
      expect(vm.editorElement).to.equal(null)
      expect(vm.aside).to.equal('')
    })
    cy.get('@save').should('have.been.calledOnceWith', true)
  })

  it('edits the new entry in the sidebar after the content is replaced and closes it if gone', () => {
    const content = [
      { id: 'a', type: 'heading', group: 'main', data: { title: 'First' } },
      { id: 'b', type: 'text', group: 'main', data: { text: 'Last' } },
    ]
    let vm, old

    mountDetail({ 'page:save': true }, { content }).then(() => {
      // the component proxy, changes through the test utils proxy aren't reactive
      vm = Cypress.vueWrapper.findComponent(PageDetail).vm.$.proxy
      old = vm.item.content[1]
      vm.editElement(old, true)
      vm.item.content = vm.item.content.map((el) => ({ ...el, data: { ...el.data } }))
      return vm.$nextTick()
    }).then(() => {
      expect(vm.editorElement).to.equal(vm.item.content[1])
      expect(vm.editorElement).not.to.equal(old)
      expect(vm.editorActions).to.equal(true)
      expect(vm.aside).to.equal('editor')

      vm.item.content = [{ ...vm.item.content[0] }]
      return vm.$nextTick()
    }).then(() => {
      expect(vm.editorElement).to.equal(null)
      expect(vm.aside).to.equal('')
      expect(vm.drawer.aside).to.equal(false)
    })

    cy.get('.fields-aside-stub').should('not.exist')
  })

  it('ignores values flushed for removed content entries', () => {
    const content = [{ id: 'a', type: 'heading', group: 'main', data: { title: 'First' } }]

    mountDetail({ 'page:save': true }, { content }).then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm.$.proxy
      const removed = { id: 'b', type: 'text', group: 'main', data: { text: 'Gone' } }

      vm._.provides.edit.update(removed, { data: { text: 'Late' } })

      expect(removed.data).to.deep.equal({ text: 'Gone' })
      expect(removed).not.to.have.property('_changed')
      expect(vm.dirty.content).not.to.equal(true)

      vm._.provides.edit.update(vm.item.content[0], { data: { title: 'New' } })

      expect(vm.item.content[0].data).to.deep.equal({ title: 'New' })
      expect(vm.item.content[0]._changed).to.equal(true)
      expect(vm.dirty.content).to.equal(true)
    })
  })

  it('adds the files of shared elements to the assets when inserting them', () => {
    mountDetail({ 'page:save': true }).then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      const file = { id: 'file-1', path: 'a.jpg' }
      const shared = { id: 'shared-1', type: 'text', files: [file] }

      const entry = vm._.provides.edit.insert(shared, null, 0, 'footer')

      expect(entry).to.include({ type: 'reference', refid: 'shared-1', group: 'footer', _changed: true })
      // the marker isn't sent to the server
      expect(vm.clean(vm.item.content, 'content')[0]).not.to.have.property('_changed')
      expect(vm.item.content).to.have.length(1)
      expect(vm.assets['file-1']).to.equal(file)
      expect(vm.elements['shared-1']).to.equal(shared)
      expect(vm.dirty.content).to.equal(true)
    })
  })

  it('marks the content sections whose lists are changed', () => {
    mountDetail({ 'page:save': true }).then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      const edit = vm._.provides.edit

      const entry = edit.insert({ type: 'text' }, null, 0, 'footer')
      expect(vm.dirty).to.deep.equal({ content: true, 'content:footer': true })
      expect(entry._changed).to.equal(true)

      vm.reset()
      expect(entry).not.to.have.property('_changed')
      expect(edit.remove(entry)).to.equal(true)
      expect(vm.dirty).to.deep.equal({ content: true, 'content:footer': true })

      vm.reset()
      vm.contentUpdated([{ id: 'e1', type: 'text', group: 'main', data: {} }], 'main')
      expect(vm.dirty).to.deep.equal({ content: true, 'content:main': true })

      // restored versions mark the sections whose number of entries differs
      vm.reset()
      vm.use({ data: { content: [...vm.item.content, { id: 'e2', type: 'text', group: 'aside', data: {} }] }, elements: [], files: {} })
      expect(vm.dirty).to.deep.equal({ content: true, page: true, 'content:aside': true })

      vm.reset()
      vm.apply({ content: [{ id: 'e2', type: 'text', group: 'aside', data: {} }] })
      expect(vm.dirty).to.deep.equal({ content: true, page: true, 'content:main': true })
    })
  })

  it('routes responsive sizes from the sidebar to the preview editor', () => {
    const element = { id: 'element-1', type: 'heading', data: { title: 'Selected' } }

    mountDetail().then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      vm.editElement(element)
      expect(vm.previewSize).to.equal('computer')
    })

    cy.get('.fields-aside-stub .btn-responsive').click()
    cy.get('.page-detail-editor-stub').should('have.attr', 'data-preview-size', 'tablet')
    cy.then(() => expect(Cypress.vueWrapper.findComponent(PageDetail).vm.previewSize).to.equal('tablet'))
  })

  it('applies the content changes sent by the content list', () => {
    mountDetail()
    cy.contains('.v-tab', 'Content').click()

    cy.then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
      const file = { id: 'file-1', path: 'a.jpg' }
      const entry = { id: 'e1', type: 'text', group: 'main', data: { text: 'Old' } }
      const assets = vm.assets

      vm.$refs.content.$emit('update:content', [entry])
      expect(vm.item.content).to.have.length(1)
      expect(vm.dirty.content).to.equal(true)

      const edit = vm._.provides.edit
      edit.patch(vm.item.content[0], { data: { text: 'New' }, _changed: true })
      expect(vm.item.content[0].data.text).to.equal('New')
      expect(vm.item.content[0]._changed).to.equal(true)

      edit.addAssets(file)
      expect(vm.assets).not.to.equal(assets)
      expect(vm.assets[file.id]).to.equal(file)

      vm.reset()
      expect(vm.item.content[0]._changed).to.equal(undefined)
    })
  })

  it('disables publish button without page:publish permission', () => {
    mountDetail({})
    cy.get('.menu-publish').first().should('be.disabled')
  })

  it('shows the translate button for variants with text:translate permission', () => {
    mountDetail({ 'page:save': true, 'text:translate': true }, { lang: 'de', source: 'en', stale: true, variants: [{ lang: 'en', source: true, state: 'current' }, { lang: 'de', state: 'stale' }] })
    cy.get('.btn-lang-switch button').click()
    cy.get('button.btn-translate-page').should('exist')
  })

  it('hides the translate button for up to date variants', () => {
    mountDetail({ 'page:save': true, 'text:translate': true }, { lang: 'de', source: 'en', stale: false, variants: [{ lang: 'en', source: true, state: 'current' }, { lang: 'de', state: 'current' }] })
    cy.get('.btn-lang-switch button').click()
    cy.get('[data-lang="de"]').should('exist')
    cy.get('button.btn-translate-page').should('not.exist')
  })

  it('hides the translate button without text:translate permission', () => {
    mountDetail({ 'page:save': true }, { lang: 'de', source: 'en', variants: [{ lang: 'en', source: true, state: 'current' }, { lang: 'de', state: 'current' }] })
    cy.get('.btn-lang-switch button').click()
    cy.get('button.btn-translate-page').should('not.exist')
  })

  it('limits the page review to the shown language variant', () => {
    mountDetail({ 'page:chat': true }, { lang: 'de', source: 'en' }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetail).vm

      expect(vm.chatContext).to.contain('"de" language variant').and.contain('lang "de"')

      vm.variantLang = 'fr'
      expect(vm.chatContext).to.contain('"fr" language variant').and.not.contain('lang "de"')
    })
  })

  it('reviews the page in the chat dialog with the live context and drops the chat when left', () => {
    let prompt = null

    cy.intercept('POST', '**/cmsapi/chat', (req) => {
      prompt = req.body.prompt
      req.reply({ headers: { 'content-type': 'text/plain' }, body: 'Rated 8 of 10\u001E', delay: 1000 })
    })
    mountDetail({ 'page:chat': true }, { lang: 'de', source: 'en' }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetail).vm

      vm.review()
      expect(modal.component.name).to.equal('ChatDialog')
      expect(modal.props.id).to.equal(vm.chatId)
      expect(modal.props.context).to.contain('"de" language variant')

      vm.variantLang = 'fr'
      expect(modal.props.context).to.contain('"fr" language variant')
      expect(useChatStore().get(vm.chatId).busy).to.equal(true)

      const controller = useChatStore().get(vm.chatId).controller
      const id = vm.chatId

      // leaving the page aborts the request, so it must have been sent before
      cy.wrap(null).should(() => expect(prompt).to.contain('Score this page')).then(() => {
        wrapper.unmount()
        expect(controller.signal.aborted).to.equal(true)
        expect(useChatStore().chats).not.to.have.property(id)
        dismiss()
      })
    })
  })

  it('hides the translate button for source variants', () => {
    mountDetail({ 'page:save': true, 'text:translate': true }, { lang: 'en', source: 'en', variants: [{ lang: 'en', source: true, state: 'current' }, { lang: 'de', state: 'current' }] })
    cy.get('.btn-lang-switch button').click()
    cy.get('button.btn-translate-page').should('not.exist')
  })

  it('renders the history button', () => {
    mountDetail()
    cy.get('button.btn-history').should('exist')
  })

  describe('computed properties', () => {
    it('hasChanged is false by default', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        expect(vm.hasChanged).to.be.false
      })
    })

    it('hasError is false by default', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        expect(vm.hasError).to.be.false
      })
    })

    it('hasChanged is true when changed has a truthy entry', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.dirty = { content: true }
        expect(vm.hasChanged).to.be.true
      })
    })

    it('hasError is true when the page props or an entry are invalid', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.error = true
        expect(vm.hasPageError).to.be.true
        expect(vm.hasError).to.be.true
      })
    })

    it('hasContentError is true when a content entry is invalid', () => {
      mountDetail({}, { content: [{ id: 'e1', type: 'text', group: 'main', data: {}, _error: true }] }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        expect(vm.hasContentError).to.be.true
        expect(vm.hasError).to.be.true
      })
    })
  })

  describe('clean()', () => {
    it('keeps the relationship belonging to a URL field', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.schemas.content = {
          hero: { fields: { title: { type: 'string' }, url: { type: 'url', rel: true } } }
        }

        const result = vm.clean([{
          type: 'hero',
          data: {
            title: 'Example',
            'url-rel': 'nofollow',
            obsolete: true,
          },
        }], 'content')

        expect(result[0].data).to.deep.equal({
          title: 'Example',
          'url-rel': 'nofollow',
        })

        vm.schemas.content.hero.fields.url.rel = false
        expect(vm.clean(result, 'content')[0].data).to.deep.equal({
          title: 'Example',
        })
      })
    })

    it('derives the files of the entries from their remaining data', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.schemas.content = {
          hero: { fields: { image: { type: 'image' }, cards: { type: 'items' }, other: { type: 'image' } } }
        }
        vm.schemas.meta = { seo: { fields: { image: { type: 'image' } } } }

        const content = vm.clean([
          {
            id: 'c1',
            type: 'hero',
            // the removed card and the dropped image are still listed
            files: ['shared', 'removed', 'dropped', 'unknown'],
            data: {
              image: { id: 'shared', type: 'file' },
              cards: [{ title: 'Pasted', image: { id: 'pasted', type: 'file' } }],
              other: null,
              obsolete: { id: 'unknown', type: 'file' },
            },
          },
          { id: 'c2', type: 'reference', refid: 'element-1' },
        ], 'content')
        const meta = vm.clean({ seo: { type: 'seo', data: { image: { id: 'new', type: 'file' } }, files: ['old'] } }, 'meta')

        expect(content[0].files).to.deep.equal(['shared', 'pasted'])
        expect(content[1]).not.to.have.property('files')
        expect(meta.seo.files).to.deep.equal(['new'])
      })
    })

    it('saves the files derived from the data instead of the stale lists', () => {
      const mutate = cy.stub().resolves({ data: { savePage: { id: '1', latest: { id: 'v2', published: false, data: '{}', created_at: '2026-01-01 00:00:00' } } } })
      const item = {
        content: [{ id: 'c1', type: 'hero', group: 'main', data: { cards: [] }, files: ['removed'] }],
        meta: { seo: { type: 'seo', data: { image: { id: 'new', type: 'file' } }, files: [] } },
      }

      mountDetail({ 'page:save': true }, item, { mutate }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.schemas.content = { hero: { fields: { cards: { type: 'items' } } } }
        vm.schemas.meta = { seo: { fields: { image: { type: 'image' } } } }
        vm.dirty = { content: true }
        return vm.save(true)
      }).then(() => {
        const input = mutate.getCalls().find((c) => c.args[0].variables.input).args[0].variables.input

        expect(JSON.parse(input.content)[0].files).to.deep.equal([])
        expect(JSON.parse(input.meta).seo.files).to.deep.equal(['new'])
      })
    })

    it('keeps a file shared by two fields when one of them drops it', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.schemas.content = { hero: { fields: { image: { type: 'image' }, gallery: { type: 'images' } } } }

        const file = { id: 'f1', type: 'file' }
        const result = vm.clean([{ id: 'c1', type: 'hero', files: ['f1'], data: { image: null, gallery: [file] } }], 'content')

        expect(result[0].files).to.deep.equal(['f1'])
      })
    })
  })

  describe('fileIds()', () => {
    const image = (id) => ({ id, type: 'file' })
    const ids = (vm) => vm.fileIds(vm.clean(vm.item.content || [], 'content'), vm.clean(vm.item.meta || {}, 'meta'), vm.clean(vm.item.config || {}, 'config'))

    it('returns empty array when content/meta/config have no files', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        expect(ids(vm)).to.deep.equal([])
      })
    })

    it('collects file IDs from the data of content, meta, config and shared elements', () => {
      const item = {
        content: [
          { id: 'c1', type: 'text', data: { gallery: [image('f1'), image('f2')] }, files: ['stale'] },
          { id: 'c2', type: 'reference', refid: 'element-1' },
        ],
        meta: { seo: { type: 'seo', data: { image: image('f4') }, files: [] } },
        config: { theme: { type: 'theme', data: { logo: image('f5') }, files: [] } },
      }
      mountDetail({}, item).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.elements = { 'element-1': { id: 'element-1', files: [{ id: 'f3' }] } }
        expect(ids(vm)).to.have.members(['f1', 'f2', 'f3', 'f4', 'f5'])
      })
    })

    it('deduplicates file IDs', () => {
      const item = {
        content: [
          { id: 'c1', type: 'text', data: { a: image('f1'), b: image('f2') } },
          { id: 'c2', type: 'text', data: { a: image('f1') } },
        ],
      }
      mountDetail({}, item).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        expect(ids(vm)).to.deep.equal(['f1', 'f2'])
      })
    })
  })

  describe('files()', () => {
    it('keeps shared-element files authoritative when an ID is also directly attached', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        const shared = Object.freeze({ id: 'f1', name: 'shared.jpg', previews: { 100: 'shared-thumb.jpg' } })
        const result = vm.files([{ id: 'f1', name: 'direct.jpg' }, { id: 'f2', name: 'other.jpg' }], {
          element: { files: [shared] }
        })
        expect(result.f1).to.equal(shared)
        expect(result.f2.name).to.equal('other.jpg')
      })
    })

    it('uses latest file data with published fields as fallback', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        const result = vm.files([
          {
            disk: 'private',
            id: 'f1',
            name: 'published.jpg',
            path: 'published.jpg',
            previews: '{"100":"published-thumb.jpg"}',
            description: '{}',
            transcription: '{}',
            latest: {
              data: '{"name":"draft.jpg","path":"draft.jpg","previews":{"100":"draft-thumb.jpg"}}',
              aux: '{"description":{"en":"Draft"}}',
            },
          },
        ])
        expect(result.f1.disk).to.equal('private')
        expect(result.f1.name).to.equal('draft.jpg')
        expect(result.f1.path).to.equal('draft.jpg')
        expect(result.f1.previews).to.deep.equal({ 100: 'draft-thumb.jpg' })
        expect(result.f1.description).to.deep.equal({ en: 'Draft' })
      })
    })
  })

  describe('versionFiles()', () => {
    it('collects the version and element files with element files taking precedence', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        const result = vm.versionFiles({
          files: [{ id: 'f1', name: 'direct.jpg' }, { id: 'f2', name: 'other.jpg' }],
          elements: [{ id: 'e1', data: 'invalid', files: [{ id: 'f1', name: 'shared.jpg' }, { id: 'f3', name: 'third.jpg' }] }]
        })
        expect(Object.keys(result)).to.have.members(['f1', 'f2', 'f3'])
        expect(result.f1.name).to.equal('shared.jpg')
        expect(result.f2.name).to.equal('other.jpg')
      })
    })
  })

  describe('chatDone()', () => {
    afterEach(() => {
      const root = document.querySelector('[data-cy-root]')
      root?.removeAttribute('data-reverb')
      root?.removeAttribute('id')
    })

    it('refreshes the page without realtime updates', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        cy.stub(vm, 'reloadable').returns(true)
        const refresh = cy.stub(vm, 'refresh')
        vm.chatDone()
        expect(refresh).to.have.been.calledOnce
      })
    })

    it('refreshes the preview by the save counter', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        cy.stub(vm, 'reload').resolves(true)
        const count = vm.savecnt
        cy.wrap(vm.refresh()).then((ok) => {
          expect(ok).to.equal(true)
          expect(vm.savecnt).to.equal(count + 1)
        })
      })
    })

    it('leaves the reload to the broadcast with realtime updates', () => {
      mountDetail().then(() => {
        const root = document.querySelector('[data-cy-root]')
        root.id = 'app'
        root.dataset.reverb = '{}'
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        cy.stub(vm, 'reloadable').returns(true)
        const refresh = cy.stub(vm, 'refresh')
        vm.chatDone()
        expect(refresh).not.to.have.been.called
      })
    })
  })

  describe('publish menu', () => {
    it('renders one publish menu with both actions', () => {
      mountDetail({ 'page:publish': true })
      cy.get('.menu-publish').should('have.length', 1).click()
      cy.get('.menu-publish-now').should('contain', 'Publish')
      cy.get('.menu-schedule-at').should('contain', 'Schedule')
    })

    it('opens menu with date and time pickers', () => {
      mountDetail({ 'page:publish': true })
      cy.get('.menu-publish').click()
      cy.get('.v-date-picker').should('exist')
      cy.get('.v-time-picker').should('exist')
    })

    it('keeps date and time pickers at equal height on desktop', () => {
      cy.viewport(1000, 800)
      mountDetail({ 'page:publish': true })
      cy.get('.menu-publish').click()
      cy.get('.v-date-picker').then($date => {
        cy.get('.v-time-picker').should($time => {
          expect($time[0].getBoundingClientRect().height).to.equal($date[0].getBoundingClientRect().height)
        })
      })
    })

    it('disables schedule action when no date selected', () => {
      mountDetail({ 'page:publish': true })
      cy.get('.menu-publish').click()
      cy.get('.menu-schedule-at').should('be.disabled')
    })

    it('schedule() combines date and time', () => {
      mountDetail({ 'page:publish': true }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.publishAt = new Date(2026, 5, 15)
        vm.publishTime = '14:30'
        cy.spy(vm, 'publish').as('publishSpy')
        vm.schedule()
        cy.get('@publishSpy').should('have.been.calledOnce').then(() => {
          const arg = vm.publish.args[0][0]
          expect(arg.getFullYear()).to.equal(2026)
          expect(arg.getMonth()).to.equal(5)
          expect(arg.getDate()).to.equal(15)
          expect(arg.getHours()).to.equal(14)
          expect(arg.getMinutes()).to.equal(30)
        })
      })
    })

    it('schedule() uses midnight when no time selected', () => {
      mountDetail({ 'page:publish': true }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.publishAt = new Date(2026, 5, 15)
        vm.publishTime = null
        cy.spy(vm, 'publish').as('publishSpy')
        vm.schedule()
        cy.get('@publishSpy').should('have.been.calledOnce').then(() => {
          const arg = vm.publish.args[0][0]
          expect(arg.getHours()).to.equal(0)
          expect(arg.getMinutes()).to.equal(0)
        })
      })
    })
  })

  describe('unsaved state', () => {
    const content = () => [{ id: 'e1', type: 'text', group: 'main', data: { text: 'a' } }]
    const saved = (changed = null) => ({
      data: {
        savePage: {
          id: '1',
          latest: { id: 'v2', published: false, created_at: '2026-01-01 00:00:00' },
          changed: changed ? JSON.stringify(changed) : null,
        },
      },
    })
    const texts = () => useMessageStore().queue.map((m) => m.text)

    // edits the content entry and the details like the edit context and the page tab do
    function edit(vm, section = 'details') {
      vm.entryChanged(vm.item.content[0], { data: { text: 'b' } })
      vm.pageUpdated({ title: 'New' }, section)
    }

    it('marks the entry, the section and the sub-section by one edit each', () => {
      mountDetail({ 'page:save': true }, { content: content() }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm
        const edits = vm.edits

        edit(vm, 'meta')
        expect(vm.edits).to.equal(edits + 2)
        expect(vm.dirty).to.deep.equal({ content: true, page: true, meta: true })
        expect(vm.item.content[0]).to.deep.include({ _changed: true, data: { text: 'b' } })
        expect(vm.hasChanged).to.equal(true)
      })
    })

    it('clears all markers after a successful save', () => {
      const mutate = cy.stub().resolves(saved())
      let vm

      mountDetail({ 'page:save': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        edit(vm)
        return vm.save(true)
      }).then((ok) => {
        expect(ok).to.equal(true)
        expect(vm.dirty).to.deep.equal({})
        expect(vm.item.content[0]).not.to.have.property('_changed')
        expect(vm.changed).to.equal(null)
        expect(vm.hasChanged).to.equal(false)
      })
    })

    it('keeps all markers if edited while saving', () => {
      let resolve
      const mutate = cy.stub().returns(new Promise((res) => (resolve = res)))
      let vm
      let promise

      mountDetail({ 'page:save': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        vm.entryChanged(vm.item.content[0], { data: { text: 'b' } })
        promise = vm.save(true)
      })

      cy.wrap(mutate).should('have.been.calledOnce').then(() => {
        vm.pageUpdated({ title: 'New' }, 'details')
        resolve(saved())
        return promise
      }).then((ok) => {
        expect(ok).to.equal(true)
        // also the markers of the saved entry stay until the next save
        expect(vm.dirty).to.deep.equal({ content: true, page: true, details: true })
        expect(vm.item.content[0]._changed).to.equal(true)
        expect(vm.item.title).to.equal('New')
        expect(vm.item.latestId).to.equal('v2')
      })
    })

    it('keeps all markers if saving fails', () => {
      const mutate = cy.stub().rejects(new Error('failed'))
      let vm

      mountDetail({ 'page:save': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        cy.stub(vm.messages, 'error')
        edit(vm, 'config')
        return vm.save(true)
      }).then((ok) => {
        expect(ok).to.equal(false)
        expect(vm.dirty).to.deep.equal({ content: true, page: true, config: true })
        expect(vm.item.content[0]._changed).to.equal(true)
        expect(vm.saving).to.equal(false)
      })
    })

    it('does not save invalid pages and keeps the error after reset', () => {
      const mutate = cy.stub()
      let vm

      mountDetail({ 'page:save': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        edit(vm)
        vm.error = true
        useMessageStore().queue = []
        return vm.save(true)
      }).then((ok) => {
        expect(ok).to.equal(false)
        expect(mutate).not.to.have.been.called
        expect(texts()).to.include('There are invalid fields, please resolve the errors first')

        // the details form reports its state itself
        vm.reset()
        expect(vm.hasError).to.equal(true)
      })
    })

    it('clears the markers after a merged save and marks resolved conflicts as changed', () => {
      const changed = {
        editor: 'other',
        latest: { id: 'v3', data: { title: 'Theirs' }, aux: {} },
        data: { title: { previous: 'Test Title', current: 'Theirs', overwritten: 'New' } },
      }
      const mutate = cy.stub().resolves(saved(changed))
      let vm

      mountDetail({ 'page:save': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        edit(vm)
        return vm.save(true)
      }).then((ok) => {
        expect(ok).to.equal(true)
        expect(vm.dirty).to.deep.equal({})
        expect(vm.item.content[0]).not.to.have.property('_changed')
        expect(vm.item.title).to.equal('Theirs')
        expect(vm.item.latestId).to.equal('v3')
        expect(vm.hasConflict).to.equal(true)
        expect(vm.hasPageConflict).to.equal(true)
        expect(toRaw(modal.props.changed)).to.equal(toRaw(vm.changed))

        vm.resolved({ section: 'data', key: 'title', value: 'New' })
        expect(vm.item.title).to.equal('New')
        expect(vm.dirty).to.deep.equal({ page: true, details: true })
        expect(vm.changed.data.title).to.include({ resolved: true, chosen: 'New' })
      })
    })

    it('clears all markers when discarding the changes', () => {
      mountDetail({ 'page:save': true }, { content: content() }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        edit(vm)
        vm.changed = { editor: 'x', data: { title: { previous: 'a', current: 'b', overwritten: 'c' } } }
        vm.use({ data: { title: 'Test Title' }, elements: [], files: {} }, true)

        expect(vm.dirty).to.deep.equal({})
        expect(vm.item.content[0]).not.to.have.property('_changed')
        expect(vm.changed).to.equal(null)
        expect(vm.restored).to.equal(false)
        expect(vm.hasChanged).to.equal(false)
      })
    })

    it('does not switch the language while publishing', () => {
      const query = cy.stub()
      const mutate = cy.stub()
      let vm
      let lang

      mountDetail({ 'page:save': true }, { content: content() }, { query, mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm.$.proxy
        lang = vm.variantLang
        vm.publishing = true
        return vm.switchLang({ code: 'de', state: 'stale' })
      }).then(() => {
        expect(mutate).not.to.have.been.called
        expect(query).not.to.have.been.called
        expect(vm.variantLang).to.equal(lang)
      })
    })

    it('keeps the language and the markers if saving before switching fails', () => {
      const query = cy.stub()
      const mutate = cy.stub().rejects(new Error('failed'))
      let vm
      let lang

      mountDetail({ 'page:save': true }, { content: content() }, { query, mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        lang = vm.variantLang
        cy.stub(vm.messages, 'error')
        edit(vm)
        return vm.switchLang({ code: 'de', state: 'stale' })
      }).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(query).not.to.have.been.called
        expect(vm.variantLang).to.equal(lang)
        expect(vm.switching).to.equal(false)
        expect(vm.dirty).to.deep.equal({ content: true, page: true, details: true })
        expect(vm.item.content[0]._changed).to.equal(true)
      })
    })

    it('does not publish edits made while saving', () => {
      let resolve
      const mutate = cy.stub().returns(new Promise((res) => (resolve = res)))
      let vm

      mountDetail({ 'page:save': true, 'page:publish': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        useMessageStore().queue = []
        vm.entryChanged(vm.item.content[0], { data: { text: 'b' } })
        vm.publish()
      })

      cy.wrap(mutate).should('have.been.calledOnce').then(() => {
        vm.pageUpdated({ title: 'New' })
        resolve(saved())
      })

      cy.wrap(null).should(() => expect(vm.publishing).to.equal(false)).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(vm.item.published).to.equal(false)
        expect(texts()).to.include('Not published, please review the changes and publish again')
        expect(vm.dirty).to.deep.equal({ content: true, page: true })
      })
    })

    it('publishes and clears the markers after saving', () => {
      const mutate = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.input ? saved() : { data: {} }))
      let vm

      mountDetail({ 'page:save': true, 'page:publish': true }, { content: content() }, { mutate }).then(({ wrapper }) => {
        vm = wrapper.findComponent(PageDetail).vm
        edit(vm)
        vm.publish()
      })

      cy.wrap(null).should(() => expect(vm.item.published).to.equal(true)).then(() => {
        expect(mutate).to.have.been.calledTwice
        expect(vm.dirty).to.deep.equal({})
        expect(vm.item.content[0]).not.to.have.property('_changed')
      })
    })
  })

  describe('conflict UI', () => {
    it('hides changes button when changed is null', () => {
      mountDetail()
      cy.get('.menu-changed').should('not.exist')
    })

    it('shows changes button when changed is set', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.changed = { editor: 'x', data: { title: { previous: 'a', current: 'b' } } }
        cy.get('.menu-changed').should('exist')
      })
    })

    it('shows changes button even when all conflicts are resolved', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.changed = { editor: 'x', data: { title: { previous: 'a', current: 'b', overwritten: 'c', resolved: true, chosen: 'c' } } }
        cy.get('.menu-changed').should('exist')
      })
    })

    it('uses warning color on save button when hasConflict is true', () => {
      mountDetail({ 'page:save': true }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.changed = { editor: 'x', data: { title: { previous: 'a', current: 'b', overwritten: 'c' } } }
        vm.dirty = { page: true }
        cy.get('.menu-save').should('have.class', 'text-warning')
      })
    })

    it('uses primary color on save button when no conflicts', () => {
      mountDetail({ 'page:save': true }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.dirty = { page: true }
        cy.get('.menu-save').should('have.class', 'text-primary')
      })
    })

    it('hasConflict is false when all conflicts are resolved', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.changed = { editor: 'x', data: { title: { previous: 'a', current: 'b', overwritten: 'c', resolved: true, chosen: 'c' } } }
        expect(vm.hasConflict).to.be.false
      })
    })

    it('marks the tab of the resolved conflict as changed', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.changed = {
          editor: 'x',
          content: { e1: { previous: 'a', current: 'b', overwritten: 'c' } },
          data: { title: { previous: 'a', current: 'b', overwritten: 'c' } },
          meta: { m1: { previous: 'a', current: 'b', overwritten: 'c' } }
        }

        // meta and config are edited in the page tab, data in its details sub-tab
        vm.resolved({ section: 'meta', key: 'm1', value: 'c' })
        expect(vm.dirty).to.deep.equal({ page: true, meta: true })

        vm.resolved({ section: 'data', key: 'title', value: 'c' })
        expect(vm.dirty).to.deep.equal({ page: true, meta: true, details: true })
        expect(vm.item.title).to.equal('c')

        vm.resolved({ section: 'content', key: 'e1', value: { id: 'e1', group: 'footer' } })
        expect(vm.dirty).to.deep.equal({ page: true, meta: true, details: true, content: true, 'content:footer': true })

        vm.resolved({ section: 'content', key: 'e1', value: 'c' })
        expect(vm.dirty).to.deep.equal({ page: true, meta: true, details: true, content: true, 'content:footer': true, 'content:main': true })
      })
    })

    it('hasConflict is true when overwritten exists without resolved', () => {
      mountDetail().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageDetail).vm
        vm.changed = { editor: 'x', data: { title: { previous: 'a', current: 'b', overwritten: 'c' } } }
        expect(vm.hasConflict).to.be.true
      })
    })
  })

  describe('language variants', () => {
    function pageData(lang, variants) {
      return {
        data: {
          page: {
            id: '1',
            lang,
            source: 'en',
            stale: false,
            has: 0,
            restricted: false,
            variants,
            latest: {
              id: 'v-' + lang,
              published: false,
              publish_at: null,
              data: JSON.stringify({ ...baseItem, lang }),
              aux: JSON.stringify({ content: [], meta: {}, config: {} }),
              editor: 'test@test.com',
              created_at: '2026-01-01 00:00:00',
              files: [],
              elements: [],
            },
          },
        },
      }
    }

    const variants = [
      { id: '1', lang: 'en', source: true, state: 'current', published: true },
      { id: '1', lang: 'de', source: false, state: 'stale', published: false },
    ]

    it('lists all site languages with the state of their variants', () => {
      const query = cy.stub().resolves(pageData('en', variants))

      mountDetail({ 'page:view': true }, {}, { query }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm
        vm.languages.available = ['en', 'de', 'fr']

        cy.wrap(null).should(() => {
          expect(vm.langs.map(({ code, state, source }) => ({ code, state, source }))).to.deep.equal([
            { code: 'en', state: 'current', source: true },
            { code: 'de', state: 'stale', source: false },
            { code: 'fr', state: 'missing', source: false },
          ])
        })
      })
    })

    it('loads the variant in the language and saves it in that language', () => {
      const query = cy.stub()
      query.onFirstCall().resolves(pageData('en', variants))
      query.resolves(pageData('de', variants))
      const mutate = cy.stub().resolves({ data: { savePage: { id: '1', latest: { id: 'v2', published: false, data: '{}', created_at: '2026-01-01 00:00:00' } } } })

      mountDetail({ 'page:view': true, 'page:save': true }, {}, { query, mutate }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm
        vm.languages.available = ['en', 'de']

        cy.wrap(null).should(() => expect(vm.item.variants).to.have.length(2))
        cy.then(() => {
          // the history of the previous variant is closed
          vm.history()
          return vm.switchLang({ code: 'de', state: 'stale' })
        })
        cy.then(() => {
          expect(modal.show).to.equal(false)
          expect(query.lastCall.args[0].variables).to.deep.include({ id: '1', lang: 'de' })
          expect(vm.variantLang).to.equal('de')
          expect(mutate).not.to.have.been.called

          vm.dirty = { page: true }
          return vm.save(true)
        })
        cy.then(() => {
          const call = mutate.getCalls().find((c) => c.args[0].variables.input)
          expect(call.args[0].variables.lang).to.equal('de')
        })
      })
    })

    it('keeps the previous language if the switched variant is not loaded', () => {
      const query = cy.stub()
      query.onFirstCall().resolves(pageData('en', variants))
      const mutate = cy.stub()

      mountDetail({ 'page:view': true, 'page:save': true }, {}, { query, mutate }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        // the user edits the shown variant while the other one is loaded
        query.callsFake(() => {
          vm.dirty = { page: true }
          return Promise.resolve(pageData('de', variants))
        })

        cy.wrap(null).should(() => expect(vm.item.variants).to.have.length(2))
        cy.then(() => vm.switchLang({ code: 'de', state: 'stale' }))
        cy.then(() => {
          expect(query.lastCall.args[0].variables.lang).to.equal('de')
          expect(vm.variantLang).to.equal('en')
          expect(vm.switching).to.be.false
        })
      })
    })

    it('does not save while switching the language', () => {
      const query = cy.stub().resolves(pageData('en', variants))
      const mutate = cy.stub()

      mountDetail({ 'page:view': true, 'page:save': true }, {}, { query, mutate }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        cy.wrap(null).should(() => expect(vm.item.variants).to.have.length(2))
        cy.then(() => {
          vm.switching = true
          vm.dirty = { page: true }
          useMessageStore().queue = []
          return vm.save(true)
        }).then((result) => {
          expect(result).to.equal(false)
          expect(mutate).not.to.have.been.called
          // also quiet saves from publishing or the leave dialog tell the user why nothing happens
          expect(useMessageStore().queue.map((m) => m.text)).to.include('Please wait until the language is switched')
        })
      })
    })

    it('creates a missing variant before switching to it', () => {
      const query = cy.stub()
      query.onFirstCall().resolves(pageData('en', variants))
      query.resolves(pageData('fr', [...variants, { id: '1', lang: 'fr', source: false, state: 'current', published: false }]))
      const mutate = cy.stub().resolves({ data: { addPageVariant: { id: '1', lang: 'fr' } } })

      const events = []
      const off = on('page', (data, name) => events.push([name, data]))

      mountDetail({ 'page:view': true, 'page:add': true }, {}, { query, mutate }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        cy.wrap(null).should(() => expect(vm.item.variants).to.have.length(2))
        cy.then(() => vm.switchLang({ code: 'fr', state: 'missing' }))
        cy.then(() => {
          off()
          expect(mutate).to.have.been.calledOnce
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: '1', lang: 'fr', access: false })
          expect(query.lastCall.args[0].variables.lang).to.equal('fr')
          expect(vm.variantLang).to.equal('fr')
          // the lists reload the page with its new variant, the edited item isn't sent
          expect(events).to.deep.equal([[CHANGED, { id: '1', lang: 'fr' }]])
        })
      })
    })

    it('queues the translation of a created variant if the user can translate', () => {
      const query = cy.stub()
      query.onFirstCall().resolves(pageData('en', variants))
      query.resolves(pageData('fr', [...variants, { id: '1', lang: 'fr', source: false, state: 'current', published: false }]))
      const mutate = cy.stub()
      mutate.onFirstCall().resolves({ data: { addPageVariant: { id: '1', lang: 'fr' } } })
      mutate.resolves({ data: { translatePage: { id: 'b1', total: 1 } } })
      // the translation store queues with the default client
      cy.stub(apolloClient, 'mutate').callsFake((...args) => mutate(...args))

      mountDetail({ 'page:view': true, 'page:add': true, 'page:save': true, 'text:translate': true }, {}, { query, mutate }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        cy.wrap(null).should(() => expect(vm.item.variants).to.have.length(2))
        cy.then(() => vm.switchLang({ code: 'fr', state: 'missing' }))
        cy.then(() => {
          expect(mutate).to.have.been.calledTwice
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: '1', lang: 'fr', access: false })
          expect(mutate.secondCall.args[0].variables).to.deep.equal({ id: ['1'], lang: ['fr'] })
          expect(vm.variantLang).to.equal('fr')
        })
      })
    })

    it('does not create a missing variant without page:add permission', () => {
      const query = cy.stub().resolves(pageData('en', variants))
      const mutate = cy.stub()

      mountDetail({ 'page:view': true }, {}, { query, mutate }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        cy.wrap(null).should(() => expect(vm.item.variants).to.have.length(2))
        cy.then(() => vm.switchLang({ code: 'fr', state: 'missing' }))
        cy.then(() => {
          expect(mutate).not.to.have.been.called
          expect(vm.variantLang).to.equal('en')
        })
      })
    })

    it('loads the history of the edited variant', () => {
      const query = cy.stub()
      query.onFirstCall().resolves(pageData('de', variants))
      query.resolves({ data: { page: { id: '1', versions: [] } } })

      mountDetail({ 'page:view': true }, {}, { query }).then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageDetail).vm

        cy.wrap(null).should(() => expect(vm.variantLang).to.equal('de'))
        cy.then(() => vm.versions('1'))
        cy.then(() => {
          expect(query.lastCall.args[0].variables).to.deep.equal({ id: '1', lang: 'de', elements: false, files: false })
        })
      })
    })

    describe('translate', () => {
      // stops polling the translation batches of the test
      afterEach(() => useTranslationStore().clear())

      const content = [
        { id: 'el1', type: 'heading', group: 'main', data: { title: 'Alt' } },
        { id: 'el2', type: 'text', group: 'main', data: { text: 'Text' } },
      ]

      function variant() {
        const page = pageData('de', variants).data.page
        page.stale = true
        page.latest.data = JSON.stringify({ ...baseItem, lang: 'de', source: 'en', title: 'Alt' })
        page.latest.aux = JSON.stringify({ content, meta: {}, config: {} })
        return page
      }

      function mountVariant(perms, apollo) {
        const query = apollo.query || cy.stub().resolves({ data: { page: variant() } })
        // the translation helpers and store use the default client
        cy.stub(apolloClient, 'query').callsFake((...args) => query(...args))
        apollo.mutate && cy.stub(apolloClient, 'mutate').callsFake((...args) => apollo.mutate(...args))
        return mountDetail({ 'page:view': true, ...perms }, {}, { ...apollo, query }).then(({ wrapper }) => {
          const vm = wrapper.findComponent(PageDetail).vm
          cy.wrap(null).should(() => expect(vm.item.lang).to.equal('de'))
          return cy.wrap(vm)
        })
      }

      function progressQuery(progress) {
        return cy.stub().callsFake(({ variables }) => Promise.resolve(variables?.batch
          ? { data: { translateProgress: progress } }
          : { data: { page: variant() } }
        ))
      }

      it('translates the variant into a new draft and reloads it', () => {
        const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 1 } } })
        const query = progressQuery({ total: 1, done: 1, failed: 0 })

        mountVariant({ 'page:save': true, 'text:translate': true }, { mutate, query }).then((vm) => {
          const add = cy.spy(vm.messages, 'add')
          const refresh = cy.spy(vm, 'refresh')

          cy.then(() => vm.translate()).then(() => {
            expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1'], lang: ['de'] })
            expect(query).to.have.been.calledWithMatch({ variables: { batch: 'batch-1' }, fetchPolicy: 'no-cache' })
            expect(vm.translating).to.equal(false)
          })
          // the finished translation is announced by the "translated" page event, which reloads the editor
          cy.wrap(null).should(() => {
            expect(add).to.have.been.calledWithMatch(/Translation saved as draft/, 'success')
            expect(refresh).to.have.been.calledOnce
          })
        })
      })

      it('reports that nothing needs to be translated', () => {
        const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 0 } } })
        const query = progressQuery({ total: 0, done: 0, failed: 0 })

        mountVariant({ 'page:save': true, 'text:translate': true }, { mutate, query }).then((vm) => {
          const add = cy.spy(vm.messages, 'add')
          const refresh = cy.spy(vm, 'refresh')

          return vm.translate().then(() => {
            expect(query).not.to.have.been.calledWithMatch({ variables: { batch: 'batch-1' } })
            expect(add).to.have.been.calledWithMatch(/Nothing to translate/, 'info')
            expect(refresh).not.to.have.been.called
            expect(vm.translating).to.equal(false)
          })
        })
      })

      it('shows an error if the translation failed', () => {
        const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 1 } } })
        const query = progressQuery({ total: 1, done: 0, failed: 1 })

        mountVariant({ 'page:save': true, 'text:translate': true }, { mutate, query }).then((vm) => {
          const add = cy.spy(vm.messages, 'add')
          const refresh = cy.spy(vm, 'refresh')

          return vm.translate().then(() => {
            expect(add).to.have.been.calledWithMatch(/1 translation failed/, 'error')
            expect(refresh).not.to.have.been.called
            expect(vm.isTranslating).to.equal(false)
          })
        })
      })

      it('shows an error if the translation could not be queued', () => {
        const mutate = cy.stub().rejects(new Error('queue failed'))

        mountVariant({ 'page:save': true, 'text:translate': true }, { mutate }).then((vm) => {
          const error = cy.stub(vm.messages, 'error')

          return vm.translate().then(() => {
            expect(error).to.have.been.calledWithMatch(/Error translating page/)
            expect(vm.isTranslating).to.equal(false)
          })
        })
      })

      it('shows the variant as translating while the batch is queued', () => {
        const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 1 } } })
        const query = progressQuery({ total: 1, done: 0, failed: 0 })

        mountVariant({ 'page:save': true, 'text:translate': true }, { mutate, query }).then((vm) => {
          vm.translate()
          // the store keeps the state after the mutation returned
          cy.wrap(vm).its('translating').should('equal', false)
          cy.wrap(vm).its('isTranslating').should('equal', true)
          cy.get('.btn-lang-switch button').should('have.class', 'v-btn--loading')
        })
      })

      it('keeps unsaved changes when the translation finishes', () => {
        mountVariant({ 'page:save': true }, {}).then((vm) => {
          const refresh = cy.stub(vm, 'refresh').resolves()

          // changes made while the translation was running
          cy.then(() => {
            vm.dirty = { page: true }
            emit('page', 'translated', { ids: ['1'], langs: ['de'] })
          })
          cy.wait(500).then(() => {
            expect(refresh).not.to.have.been.called

            // translations of other pages are ignored
            vm.dirty = {}
            emit('page', 'translated', { ids: ['2'], langs: ['de'] })
          })
          cy.wait(500).then(() => {
            expect(refresh).not.to.have.been.called
            emit('page', 'translated', { ids: ['1'], langs: ['de'] })
          })
          cy.wrap(null).should(() => expect(refresh).to.have.been.calledOnce)
        })
      })

      it('marks the variant as up to date without changing it', () => {
        const mutate = cy.stub().resolves({ data: { ignoreChanges: [{ id: '1', stale: false }] } })

        const events = []
        const off = on('page', (data, name) => events.push([name, data]))

        mountVariant({ 'page:save': true }, { mutate }).then((vm) => {
          cy.get('.btn-lang-switch button').click()
          cy.get('button.btn-ignore-changes').should('exist')

          return cy.then(() => vm.ignoreChanges()).then(() => {
            off()
            // only the changed state is sent to the lists, the item may contain unsaved edits
            expect(events).to.deep.equal([[CHANGED, { id: '1', lang: 'de', stale: false }]])
            expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1'], lang: 'de' })
            expect(vm.item.stale).to.equal(false)
            expect(vm.item.variants.find((v) => v.lang === 'de').state).to.equal('current')
          })
        })
        cy.get('button.btn-ignore-changes').should('not.exist')
      })

      it('marks the variant as outdated when saving a restored version', () => {
        const latest = { id: 'v3', published: false, created_at: '2026-01-01 00:00:00' }
        const mutate = cy.stub().resolves({ data: { savePage: { id: '1', stale: true, latest } } })

        mountVariant({ 'page:save': true }, { mutate }).then((vm) => {
          vm.item.stale = false
          vm.item.variants = vm.item.variants.map((v) => (v.lang === 'de' ? { ...v, state: 'current' } : v))
          vm.use({ data: { title: 'Older' }, elements: [], files: {} })
          expect(vm.restored).to.equal(true)

          return vm.save().then(() => {
            const call = mutate.getCalls().find((c) => c.args[0].variables.input)
            expect(call.args[0].variables).to.deep.include({ lang: 'de', restore: true })
            expect(vm.restored).to.equal(false)
            expect(vm.item.stale).to.equal(true)
            expect(vm.item.variants.find((v) => v.lang === 'de').state).to.equal('stale')
          })
        })
      })

      it('does not restore when discarding unsaved changes', () => {
        mountVariant({ 'page:save': true }, {}).then((vm) => {
          vm.use({ data: { title: 'Alt' }, elements: [], files: {} }, true)
          expect(vm.restored).to.equal(false)
          vm.apply({ title: 'Older' })
          expect(vm.restored).to.equal(true)
        })
      })
    })
  })
})
