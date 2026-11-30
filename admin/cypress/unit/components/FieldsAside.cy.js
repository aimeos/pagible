import { h, reactive } from 'vue'
import FieldsAside from '../../../js/components/FieldsAside.vue'
import { close, dismiss, modal } from '../../../js/modal'
import { useDrawerStore, useSchemaStore } from '../../../js/stores'

const stubs = {
  Fields: { template: '<div class="fields-stub" />' },
}

const defaultSchemas = {
  content: {
    heading: { fields: { title: { type: 'string', label: 'Title' } } },
    text: { fields: { text: { type: 'text', label: 'Text' } } },
  },
}

const element = {
  type: 'heading',
  data: { title: 'Hello' },
  files: [],
  _changed: false,
  _error: false,
}

// edit context applying the patches like the owning page does
function context(change = () => {}) {
  const patch = cy.spy((entry, values) => Object.assign(entry, values))
  const retype = cy.spy((entry, type) => {
    Object.assign(entry, { type, _changed: true, _error: undefined })
    change('content')
  })
  const insert = cy.spy((item, near, pos, group) => ({ id: 'new', type: item.type, group, _changed: true }))
  const remove = cy.spy(() => true)
  const update = cy.spy((entry, values, key = 'content') => {
    Object.assign(entry, values, { _changed: true })
    change(key)
  })

  return { assets: {}, change, insert, patch, remove, retype, update }
}

function mountAside(props = {}, schemas = {}, edit = context()) {
  return cy.mount(FieldsAside, {
    props: {
      element: reactive({ ...element }),
      ...props,
    },
    global: {
      stubs,
      provide: { edit },
      plugins: [{
        install() {
          const drawer = useDrawerStore()
          const store = useSchemaStore()
          drawer.aside = true
          Object.assign(store, { ...defaultSchemas, ...schemas })
        }
      }],
    },
  })
}

describe('FieldsAside', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  afterEach(() => {
    dismiss()
  })

  it('renders the content element editor in a navigation drawer', () => {
    cy.viewport(1000, 720)
    mountAside()
    cy.get('.v-navigation-drawer')
      .should('exist')
      .and('have.attr', 'aria-label', 'Content Element')
      .and('have.css', 'border-start-start-radius', '8px')
      .and('have.css', 'border-top-right-radius', '0px')
      .and('have.css', 'border-bottom-right-radius', '0px')
      .and('have.css', 'border-bottom-left-radius', '0px')
      .and('have.css', 'overflow', 'hidden')
    cy.get('.v-dialog').should('not.exist')
  })

  it('keeps the drawer label without rendering it as a header title', () => {
    mountAside()
    cy.get('.v-navigation-drawer').should('have.attr', 'aria-label', 'Content Element')
    cy.get('.v-toolbar-title').should('not.exist')
  })

  it('renders the close button first in the header', () => {
    mountAside()
    cy.get('.v-toolbar button').first().should('have.attr', 'aria-label', 'Close')
  })

  it('uses the theme surface header background', () => {
    mountAside()
    cy.get('.element-toolbar').should('have.class', 'bg-surface')
  })

  it('shows the element type between the header and fields', () => {
    mountAside()
    cy.get('.element-toolbar + .element-info + .fields').should('exist')
    cy.get('.element-type').should('contain', 'heading')
  })

  it('switches the element type and can revert the element', () => {
    const change = cy.spy()
    const edit = context(change)
    mountAside({ actions: true }, {}, edit)
    cy.get('.btn-revert').should('be.disabled')
    cy.get('.btn-change-type').click()
    cy.then(() => {
      expect(modal.props).to.deep.equal({ elements: false, lang: null })
      close({ type: 'text' })
    })

    cy.get('.element-type').should('contain', 'text')
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      expect(aside.vm.element.type).to.equal('text')
      expect(aside.vm.element._changed).to.equal(true)
      expect(aside.vm.element._error).to.equal(undefined)
      expect(change).to.have.been.calledOnceWith('content')
      expect(edit.retype).to.have.been.calledOnceWith(aside.vm.element, 'text')
    })

    cy.get('.btn-revert').should('not.be.disabled').click()
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      expect(aside.vm.element.type).to.equal('heading')
      expect(aside.vm.element.data).to.deep.equal({ title: 'Hello' })
      expect(aside.vm.element._changed).to.equal(false)
      expect(change).to.have.been.calledTwice
    })
  })

  it('ignores values set by hidden fields when comparing and reverting', () => {
    const edit = context()
    const schemas = {
      content: {
        ...defaultSchemas.content,
        blog: { fields: { title: { type: 'string' }, action: { type: 'hidden', value: 'Blog' } } },
      },
    }
    // sets the hidden value on mount and whenever it's replaced, like the Hidden field
    const hidden = {
      props: ['data'],
      emits: ['update:data'],
      watch: {
        data: {
          immediate: true,
          handler(data) {
            if (data?.action !== 'Blog') this.$emit('update:data', { ...data, action: 'Blog' })
          }
        }
      },
      render() {
        return h('button', {
          class: 'fields-stub',
          onClick: () => this.$emit('update:data', { ...this.data, title: 'New' })
        }, 'Change')
      }
    }

    cy.mount(FieldsAside, {
      props: { actions: true, element: reactive({ type: 'blog', data: { title: 'Hello' } }) },
      global: {
        provide: { edit },
        stubs: { Fields: hidden },
        plugins: [{
          install() {
            useDrawerStore().aside = true
            Object.assign(useSchemaStore(), schemas)
          }
        }],
      },
    })

    cy.get('.btn-revert').should('be.disabled')
    cy.get('.fields-stub').click()
    cy.get('.btn-revert').should('not.be.disabled').click()
    cy.get('.btn-revert').should('be.disabled')
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      expect(aside.vm.element.data).to.deep.equal({ title: 'Hello', action: 'Blog' })
      expect(aside.vm.modified).to.equal(false)
    })
  })

  it('hides type management buttons for readonly elements', () => {
    mountAside({ actions: true, readonly: true })
    cy.get('.btn-change-type').should('not.exist')
    cy.get('.btn-revert').should('not.exist')
  })

  it('shows content management actions for editable selected elements', () => {
    mountAside({ actions: true })
    cy.get('.v-toolbar .v-spacer').should('exist')
    cy.get('.btn-add-before').should('exist')
    cy.get('.btn-add-after').should('exist')
    cy.get('.btn-remove').should('exist')
  })

  it('centers element actions and places the responsive selector last', () => {
    mountAside({ actions: true })
    cy.get('.element-toolbar button').last().should('have.class', 'btn-responsive')
    cy.get('.element-toolbar').then(($toolbar) => {
      cy.get('.element-actions').then(($actions) => {
        const toolbar = $toolbar[0].getBoundingClientRect()
        const actions = $actions[0].getBoundingClientRect()

        expect(actions.left + actions.width / 2).to.be.closeTo(toolbar.left + toolbar.width / 2, 1)
      })
    })
  })

  it('offers mobile, tablet, and computer preview sizes', () => {
    mountAside({ previewSize: 'computer' })
    cy.get('.btn-responsive').click()
    cy.get('.preview-size-option').should('have.length', 3)
    cy.contains('.preview-size-option', 'Mobile').should('contain', '384 px')
    cy.contains('.preview-size-option', 'Tablet').should('contain', '768 px')
    cy.contains('.preview-size-option', 'Computer').should('contain', 'Full width')
    cy.contains('.preview-size-option', 'Mobile').click()
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      expect(aside.emitted('update:previewSize')).to.deep.equal([['mobile']])
    })
  })

  it('hides content management actions without permission or a selected element', () => {
    mountAside()
    cy.get('.btn-add-before').should('not.exist')
    cy.get('.btn-add-after').should('not.exist')
    cy.get('.btn-remove').should('not.exist')
  })

  it('adds and removes elements by the edit context and selects the result', () => {
    const edit = context()
    const entry = { id: 'ref-1', group: 'footer', type: 'reference', refid: 'shared-1' }

    mountAside({ actions: true, entry }, {}, edit)
    cy.get('.btn-add-before').click()
    cy.then(() => {
      expect(modal.props.elements).to.equal(true)
      close({ type: 'text' })
    })
    cy.get('.btn-add-after').click()
    cy.then(() => close({ type: 'text' }))
    cy.get('.btn-remove').click()
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      expect(edit.insert.firstCall.args).to.deep.equal([{ type: 'text' }, entry, 0, 'footer'])
      expect(edit.insert.secondCall.args.slice(1)).to.deep.equal([entry, 1, 'footer'])
      expect(edit.remove).to.have.been.calledOnceWith(entry)
      expect(edit.retype).not.to.have.been.called
      expect(aside.emitted('edit')).to.deep.equal([
        [{ id: 'new', type: 'text', group: 'footer', _changed: true }],
        [{ id: 'new', type: 'text', group: 'footer', _changed: true }],
        [null],
      ])
    })
  })

  it('closes the schema dialog without a change after the page was saved', () => {
    const edit = context()
    let chosen

    mountAside({ actions: true }, {}, edit)
    cy.get('.btn-add-after').click()
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      chosen = aside.vm.dialog
      expect(modal.show).to.equal(true)
      // called by the watchers of the saved count and the element
      aside.vm.snapshot()
    })
    cy.then(() => chosen).then((value) => {
      expect(value).to.equal(false)
      expect(modal.show).to.equal(false)
      expect(edit.insert).not.to.have.been.called
    })
  })

  it('targets the element itself without a content entry and keeps it if not removed', () => {
    const edit = context()
    edit.remove = cy.spy(() => false)

    mountAside({ actions: true }, {}, edit)
    cy.get('.btn-remove').click()
    cy.then(() => {
      const aside = Cypress.vueWrapper.findComponent(FieldsAside)
      expect(edit.remove).to.have.been.calledOnceWith(aside.vm.element)
      expect(aside.emitted('edit')).to.equal(undefined)
    })
  })

  it('asks the host to close the drawer', () => {
    const onClose = cy.spy().as('close')

    mountAside({ onClose })
    cy.get('button[aria-label="Close"]').click()
    cy.get('@close').should('have.been.calledOnce')
  })

  it('does not mark the page again when the sidebar is closed', () => {
    const onChange = cy.spy().as('change')

    mountAside({ element: { ...element, _changed: true } }, {}, context(onChange))
    cy.get('button[aria-label="Close"]').click()
    cy.get('@change').should('not.have.been.called')
  })

  it('reports field changes immediately', () => {
    const onChange = cy.spy().as('change')
    const edit = context(onChange)

    cy.mount(FieldsAside, {
      props: { element: reactive({ ...element }) },
      global: {
        provide: { edit },
        stubs: {
          Fields: {
            render() { return h('button', { class: 'fields-stub', onClick: () => this.$emit('update:data', { title: 'New' }) }, 'Change') },
            emits: ['update:data'],
          },
        },
        plugins: [{
          install() {
            useDrawerStore().aside = true
            Object.assign(useSchemaStore(), defaultSchemas)
          }
        }],
      },
    })

    cy.get('.fields-stub').click()
    cy.get('@change').should('have.been.calledOnceWith', 'content')
    cy.then(() => {
      expect(edit.update.firstCall.args[1]).to.deep.equal({ data: { title: 'New' } })
      expect(edit.update.firstCall.args[0]._changed).to.equal(true)
    })
  })

  it('applies a flush while unmounting to the element the fields were rendered for', () => {
    const edit = context()
    const first = reactive({ ...element, id: 'a', data: { title: 'A' } })
    const second = reactive({ ...element, id: 'b', data: { title: 'B' } })
    const state = reactive({ element: first })

    cy.mount({ render: () => h(FieldsAside, { element: state.element }) }, {
      global: {
        provide: { edit },
        stubs: {
          Fields: {
            beforeUnmount() { this.$emit('update:data', { title: 'Late' }) },
            render() { return h('div', { class: 'fields-stub' }, this.$attrs.data?.title) },
            emits: ['update:data'],
          },
        },
        plugins: [{
          install() {
            useDrawerStore().aside = true
            Object.assign(useSchemaStore(), defaultSchemas)
          }
        }],
      },
    })

    cy.contains('.fields-stub', 'A').then(() => { state.element = second })
    cy.contains('.fields-stub', 'B').then(() => {
      expect(edit.update).to.have.been.calledOnce
      expect(edit.update.firstCall.args[0]).to.equal(first)
      expect(first.data).to.deep.equal({ title: 'Late' })
      expect(second.data).to.deep.equal({ title: 'B' })
    })
  })

  it('applies the flush to the previous element if the next one is readonly', () => {
    const edit = context()
    const first = reactive({ ...element, id: 'a', data: { title: 'A' } })
    const second = reactive({ ...element, id: 'b', data: { title: 'B' } })
    const state = reactive({ element: first, readonly: false })

    cy.mount({ render: () => h(FieldsAside, { element: state.element, readonly: state.readonly }) }, {
      global: {
        provide: { edit },
        stubs: {
          Fields: {
            beforeUnmount() { this.$emit('update:data', { title: 'Late' }) },
            render() { return h('div', { class: 'fields-stub' }, this.$attrs.data?.title) },
            emits: ['update:data'],
          },
        },
        plugins: [{
          install() {
            useDrawerStore().aside = true
            Object.assign(useSchemaStore(), defaultSchemas)
          }
        }],
      },
    })

    cy.contains('.fields-stub', 'A').then(() => {
      state.element = second
      state.readonly = true
    })
    cy.contains('.fields-stub', 'B').then(() => {
      expect(edit.update).to.have.been.calledOnce
      expect(edit.update.firstCall.args[0]).to.equal(first)
      expect(first.data).to.deep.equal({ title: 'Late' })
      expect(second.data).to.deep.equal({ title: 'B' })
    })
  })

  // fields stub changing the title and back to the value it was rendered with
  const toggle = {
    props: ['data'],
    emits: ['update:data'],
    created() { this.initial = this.data?.title },
    render() {
      return h('div', { class: 'fields-stub' }, [
        h('span', { class: 'title' }, this.data?.title),
        h('button', { class: 'btn-new', onClick: () => this.$emit('update:data', { ...this.data, title: 'New' }) }, 'New'),
        h('button', { class: 'btn-back', onClick: () => this.$emit('update:data', { ...this.data, title: this.initial }) }, 'Back'),
      ])
    },
  }

  function mountToggle(state) {
    return cy.mount({ render: () => (state.shown ? h(FieldsAside, { element: state.element, saveCount: state.saves }) : null) }, {
      global: {
        provide: { edit: context() },
        stubs: { Fields: toggle },
        plugins: [{
          install() {
            useDrawerStore().aside = true
            Object.assign(useSchemaStore(), defaultSchemas)
          }
        }],
      },
    })
  }

  it('marks the element as modified at once and compares it after the last change', () => {
    const state = reactive({ element: reactive({ ...element, id: 'a', data: { title: 'A' } }), saves: 0, shown: true })

    mountToggle(state)
    cy.contains('.fields-stub .title', 'A').then(() => {
      cy.clock(null, ['setTimeout', 'clearTimeout'])
    })
    cy.get('.btn-new').click()
    cy.contains('.fields-stub .title', 'New').then(() => {
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(true)
    })
    cy.get('.btn-back').click()
    cy.contains('.fields-stub .title', 'A').then(() => {
      // not compared before the delay is over
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(true)
    })
    cy.tick(300).then(() => {
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(false)
    })
  })

  it('drops a pending comparison if another element is edited', () => {
    const second = reactive({ ...element, id: 'b', data: { title: 'B' } })
    const state = reactive({ element: reactive({ ...element, id: 'a', data: { title: 'A' } }), saves: 0, shown: true })

    mountToggle(state)
    cy.contains('.fields-stub .title', 'A').then(() => {
      cy.clock(null, ['setTimeout', 'clearTimeout'])
    })
    cy.get('.btn-new').click()
    cy.contains('.fields-stub .title', 'New')
    cy.get('.btn-back').click()
    cy.contains('.fields-stub .title', 'A').then(() => { state.element = second })
    cy.contains('.fields-stub .title', 'B').then(() => {
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(false)
      // a comparison running now would mark the new element as modified
      second.data = { title: 'Other' }
    })
    cy.tick(300).then(() => {
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(false)
    })
  })

  it('drops a pending comparison after the page was saved', () => {
    const state = reactive({ element: reactive({ ...element, id: 'a', data: { title: 'A' } }), saves: 0, shown: true })

    mountToggle(state)
    cy.contains('.fields-stub .title', 'A').then(() => {
      cy.clock(null, ['setTimeout', 'clearTimeout'])
    })
    cy.get('.btn-new').click()
    cy.contains('.fields-stub .title', 'New')
    cy.get('.btn-back').click()
    cy.contains('.fields-stub .title', 'A').then(() => { state.saves++ })
    // the saveCount watcher runs after the next render, the saved page isn't visible in the content
    cy.wrap(null).should(() => {
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(false)
    })
    cy.then(() => {
      // a comparison running now would mark the element as modified because the data differs from the snapshot
      state.element.data = { title: 'Other' }
    })
    cy.contains('.fields-stub .title', 'Other')
    cy.tick(300).then(() => {
      expect(Cypress.vueWrapper.findComponent(FieldsAside).vm.modified).to.equal(false)
    })
  })

  it('drops a pending comparison when unmounted', () => {
    const state = reactive({ element: reactive({ ...element, id: 'a', data: { title: 'A' } }), saves: 0, shown: true })
    let aside

    mountToggle(state)
    cy.contains('.fields-stub .title', 'A').then(() => {
      cy.clock(null, ['setTimeout', 'clearTimeout'])
    })
    cy.get('.btn-new').click()
    cy.contains('.fields-stub .title', 'New')
    cy.get('.btn-back').click()
    cy.contains('.fields-stub .title', 'A').then(() => {
      aside = Cypress.vueWrapper.findComponent(FieldsAside).vm
      state.shown = false
    })
    cy.get('.fields-stub').should('not.exist')
    // the comparison would reset it because the title was changed back
    cy.tick(300).then(() => expect(aside.modified).to.equal(true))
  })

  it('does not render a local save button for changed elements', () => {
    mountAside({ element: { ...element, _changed: true } })
    cy.contains('.v-btn', 'Save').should('not.exist')
  })

  it('uses a full-width touch-friendly editor on mobile', () => {
    cy.viewport(375, 667)
    mountAside({ actions: true })
    cy.get('.v-navigation-drawer').should('have.css', 'width', '375px')
    cy.get('.v-navigation-drawer').should('have.css', 'border-top-left-radius', '0px')
    cy.get('.element-toolbar').should('have.css', 'position', 'sticky')
    cy.get('.element-toolbar button').first().should('have.css', 'min-height', '44px')
    cy.get('.fields').should('have.css', 'padding-left', '12px')
  })

  it('renders the Fields component', () => {
    mountAside()
    cy.get('.fields-stub').should('exist')
  })
})
