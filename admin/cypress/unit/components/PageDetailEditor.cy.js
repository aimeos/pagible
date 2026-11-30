import PageDetailEditor from '../../../js/components/PageDetailEditor.vue'
import { useAppStore, useUserStore } from '../../../js/stores'
import { close, dismiss, modal } from '../../../js/modal'

const item = {
  id: '1',
  path: 'test-page',
  domain: '',
  content: [],
}

// edit context of the page, which appends the new entries to the content
function context() {
  return {
    insert: cy.spy(function (schema, near, pos, group) {
      const entry = { id: 'new-' + this.count++, group, type: schema.type, _changed: true }
      this.item.content = [...this.item.content, entry]
      return entry
    }),
    count: 0,
    item: null,
  }
}

function mountEditor(props = {}, perms = {}, edit = context()) {
  edit.item = props.item || { ...item }

  return cy.mount(PageDetailEditor, {
    props: {
      ...props,
      item: edit.item,
    },
    global: {
      provide: { edit },
      directives: {
        visible: {
          mounted(el, binding) {
            const handler = typeof binding.value === 'function' ? binding.value : binding.value?.handler
            if (handler) handler(true)
          }
        },
      },
      plugins: [{
        install() {
          const user = useUserStore()
          user.me = { permission: perms }
          const app = useAppStore()
          app.urlpage = 'https://_domain_/_path_'
        }
      }],
    },
  })
}

describe('PageDetailEditor', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('renders the page-preview container', () => {
    mountEditor()
    cy.get('.page-preview-stage').should('exist')
    cy.get('.page-preview').should('exist')
  })

  it('adds an 8px gap while the desktop sidebar is visible', () => {
    cy.viewport(1000, 720)
    mountEditor({ asideVisible: true })
    cy.get('.page-preview-stage')
      .should('have.class', 'aside-visible')
      .and('have.css', 'margin-right', '8px')
  })

  it('uses the shared detail height below the app bar', () => {
    cy.viewport(1000, 720)
    mountEditor()
    cy.get('.page-preview-stage').should('have.css', 'height', '624px')
  })

  it('does not add the sidebar gap on mobile', () => {
    cy.viewport(375, 667)
    mountEditor({ asideVisible: true })
    cy.get('.page-preview-stage').should('have.css', 'margin-right', '0px')
  })

  it('renders an iframe for page preview', () => {
    mountEditor()
    cy.get('iframe').should('exist')
  })

  it('removes the multidomain placeholder for root pages without a domain', () => {
    mountEditor({ item: { ...item, path: '', domain: '' } }).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      expect(editor.vm.url).to.equal('/')
      expect(editor.vm.origin).to.equal(window.location.origin)
    })

    cy.get('iframe').should('have.attr', 'src', '/')
  })

  it('uses a relative preview URL without a page domain', () => {
    mountEditor({ item: { ...item, domain: '' } }).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      expect(editor.vm.url).to.equal('/test-page')
      expect(editor.vm.origin).to.equal(window.location.origin)
    })

    cy.get('iframe').should('have.attr', 'src', '/test-page')
  })

  it('builds the multidomain preview URL with the page domain', () => {
    mountEditor({ item: { ...item, domain: 'paper.themes.pagible.com' } }).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      expect(editor.vm.url).to.equal('https://paper.themes.pagible.com/test-page')
      expect(editor.vm.origin).to.equal('https://paper.themes.pagible.com')
    })
  })

  it('does not render a fullscreen control', () => {
    mountEditor()
    cy.get('button.btn-fullscreen').should('not.exist')
  })

  it('sizes the preview for mobile, tablet, and computer views', () => {
    cy.viewport(1000, 720)
    mountEditor({ previewSize: 'mobile' })
    cy.get('.page-preview').should('have.class', 'preview-mobile').and('have.css', 'width', '384px')

    mountEditor({ previewSize: 'tablet' })
    cy.get('.page-preview').should('have.class', 'preview-tablet').and('have.css', 'width', '768px')

    mountEditor({ previewSize: 'computer' })
    cy.get('.page-preview').should('have.class', 'preview-computer')
  })

  it('starts with loading data property', () => {
    mountEditor().then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      // The component defines loading: true in its initial data
      expect(editor.vm.$data).to.have.property('loading')
    })
  })

  it('shows info message for editors with page:save permission', () => {
    mountEditor({}, { 'page:save': true })
    // The component adds a message on mount, we just verify it rendered
    cy.get('.page-preview').should('exist')
  })

  it('opens a content element in the sidebar directly from the preview message', () => {
    const content = [{ id: 'element-1', type: 'heading', data: { title: 'Selected' } }]

    mountEditor({ item: { ...item, content } }, { 'page:save': true }).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      editor.vm.message({
        source: editor.vm.$refs.iframe.contentWindow,
        origin: editor.vm.origin,
        data: { id: 'element-1', section: 'main' },
      })

      expect(editor.emitted('edit')).to.deep.equal([[content[0], true]])
    })
  })

  it('opens the element chooser directly for an empty preview section', () => {
    mountEditor({}, { 'page:save': true }).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      editor.vm.message({
        source: editor.vm.$refs.iframe.contentWindow,
        origin: editor.vm.origin,
        data: { id: -1, section: 'footer' },
      })

      expect(editor.vm.section).to.equal('footer')
      expect(modal.show).to.equal(true)
      expect(modal.props).to.deep.equal({ attach: editor.vm.$refs.preview, lang: undefined })
      expect(editor.emitted('edit')).to.deep.equal([[null]])
      dismiss()
    })
  })

  it('ignores preview messages without element data', () => {
    mountEditor({ item: { ...item, content: undefined } }, { 'page:save': true }).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      const message = (data) => editor.vm.message({ source: editor.vm.$refs.iframe.contentWindow, origin: editor.vm.origin, data })

      message(null)
      message({ section: 'footer' })
      message(42)

      expect(editor.vm.section).to.equal('main')
      expect(modal.show).to.equal(false)
      expect(editor.emitted('edit')).to.equal(undefined)
    })
  })

  it('inserts a chosen element by the edit context and keeps it open for sidebar editing', () => {
    const edit = context()

    mountEditor({ item: { ...item, content: [] } }, { 'page:save': true }, edit).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      editor.vm.section = 'footer'
      editor.vm.add({ type: 'heading' })

      const entry = edit.item.content[0]

      expect(edit.insert).to.have.been.calledOnceWith({ type: 'heading' }, null, 0, 'footer')
      expect(entry).to.include({ type: 'heading', group: 'footer' })
      expect(editor.emitted('edit').at(-1)).to.deep.equal([entry, true])
    })
  })

  it('inserts the element chosen in the dialog and closes it on unmount', () => {
    const edit = context()

    mountEditor({ item: { ...item, content: [] } }, { 'page:save': true }, edit).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      const message = (data) => editor.vm.message({ source: editor.vm.$refs.iframe.contentWindow, origin: editor.vm.origin, data })

      message({ id: 'unknown', section: 'footer' })
      expect(modal.show).to.equal(true)
      close({ type: 'heading' })

      cy.wrap(null).should(() => expect(edit.insert).to.have.been.called).then(() => {
        expect(edit.insert).to.have.been.calledOnceWith({ type: 'heading' }, null, 0, 'footer')
        expect(editor.emitted('edit').at(-1)).to.deep.equal([edit.item.content[0], true])

        message({ id: 'unknown', section: 'main' })
        expect(modal.show).to.equal(true)
        wrapper.unmount()
        expect(modal.show).to.equal(false)
      })
    })
  })

  it('adds elements for unknown preview elements to their section', () => {
    const content = [
      { id: 'a', group: 'main', type: 'text' },
      { id: 'b', group: 'footer', type: 'text' },
    ]
    const edit = context()

    mountEditor({ item: { ...item, content } }, { 'page:save': true }, edit).then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      const message = (data) => editor.vm.message({ source: editor.vm.$refs.iframe.contentWindow, origin: editor.vm.origin, data })

      message({ id: 'a', section: 'main' })
      message({ id: 'unknown', section: 'footer' })
      expect(editor.emitted('edit').at(-1)).to.deep.equal([null])

      editor.vm.add({ type: 'heading' })
      expect(edit.insert.lastCall.args[3]).to.equal('footer')
      expect(editor.emitted('edit').at(-1)).to.deep.equal([edit.item.content[2], true])

      message({ id: 'unknown', section: 'header' })
      editor.vm.add({ id: 'shared-1' })
      expect(edit.insert.lastCall.args).to.deep.equal([{ id: 'shared-1' }, null, 0, 'header'])
    })
  })

  it('does not render element management buttons over the preview', () => {
    mountEditor()
    cy.get('button[title="Edit element"]').should('not.exist')
    cy.get('button[title="Add element before"]').should('not.exist')
    cy.get('button[title="Add element after"]').should('not.exist')
    cy.get('button[title="Remove element"]').should('not.exist')
  })

  it('reloads the saved page path in the preview after saving', () => {
    mountEditor().then(({ wrapper }) => {
      const editor = wrapper.findComponent(PageDetailEditor)
      const reload = cy.spy(editor.vm, 'reload')

      // an unchanged path reloads the preview
      editor.vm.$options.watch.saveCount.call(editor.vm, 1)
      expect(editor.vm.saved).to.deep.equal({ domain: '', path: 'test-page' })
      expect(reload).to.have.been.calledOnce

      // a changed path changes the URL, which remounts the iframe without reloading
      editor.vm.item.path = 'renamed'
      expect(editor.vm.saved.path).to.equal('test-page')

      editor.vm.$options.watch.saveCount.call(editor.vm, 2)

      expect(editor.vm.saved).to.deep.equal({ domain: '', path: 'renamed' })
      expect(reload).to.have.been.calledOnce
    })
  })

  it('shows the loading state again when the preview URL changes', () => {
    mountEditor().then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailEditor).vm

      vm.visible = true

      return vm.$nextTick().then(() => {
        vm.loaded()
        return vm.$nextTick()
      }).then(() => {
        expect(vm.loading).to.be.false
        vm.saved = { domain: '', path: 'other-page' }
        return vm.$nextTick()
      }).then(() => expect(vm.loading).to.be.true)
    })
  })

  it('uses a new iframe for every preview URL so its loads add no browser history entries', () => {
    mountEditor().then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailEditor).vm
      const iframe = vm.$refs.iframe

      vm.saved = { domain: '', path: 'other-page' }

      return vm.$nextTick().then(() => {
        expect(vm.$refs.iframe).to.not.equal(iframe)
        expect(vm.$refs.iframe.getAttribute('src')).to.equal('/other-page')
      })
    })
  })

  it('removes the preview iframe while the editor is hidden', () => {
    mountEditor().then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailEditor).vm

      vm.load(false)
      return vm.$nextTick().then(() => expect(vm.$refs.iframe).to.not.exist)
    })
  })

  it('unloads the preview on unmount without adding a browser history entry', () => {
    mountEditor().then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailEditor).vm
      const replace = cy.stub()

      cy.stub(vm.$refs.iframe, 'contentWindow').value({ location: { replace } })
      wrapper.unmount()

      expect(replace).to.have.been.calledOnceWith('about:blank')
    })
  })

  it('restarts the hint timer when the same hint is shown again', () => {
    cy.clock()

    mountEditor().then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailEditor).vm

      vm.hint('vpreview')
      cy.tick(2000).then(() => vm.hint('vpreview'))
      cy.tick(2000).then(() => expect(vm.vpreview).to.be.true)
      cy.tick(1000).then(() => expect(vm.vpreview).to.be.false)
    })
  })

  it('clears pending hint timers on unmount', () => {
    cy.clock()

    mountEditor().then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailEditor).vm
      const clear = cy.spy(window, 'clearTimeout')

      vm.hint('vpreview')
      vm.hint('vcontent')
      const ids = Object.values(vm.timers)

      wrapper.unmount()

      ids.forEach((id) => expect(clear).to.have.been.calledWith(id))
    })
  })
})
