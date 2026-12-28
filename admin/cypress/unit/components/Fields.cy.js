import { h, nextTick, reactive, ref } from 'vue'
import Fields from '../../../js/components/Fields.vue'
import { useSchemaStore, useUserStore } from '../../../js/stores'

const stubs = {
  String: { render() { return h('div', { class: 'field-string' }) } },
  Text: { render() { return h('input', { class: 'field-text' }) } },
  File: { props: ['label'], render() { return h('div', { class: 'field-file' }, this.label) } },
  Images: { props: ['label'], render() { return h('div', { class: 'field-images' }, this.label) } },
  Hidden: { render() { return h('div', { class: 'field-hidden' }) } },
  Number: { render() { return h('div', { class: 'field-number' }) } },
  Url: {
    props: ['rel'],
    emits: ['update:rel'],
    render() {
      return h('button', {
        class: 'field-url',
        onClick: () => this.$emit('update:rel', 'nofollow')
      }, this.rel || 'none')
    }
  },
}

const fields = {
  title: { type: 'string', label: 'Title' },
  body: { type: 'text', label: 'Body text' },
}

// the fields are resolved from the schemas of the "test" type
function mountFields({ fields: defs = fields, ...props } = {}, perms = {}, edit = null) {
  return cy.mount(Fields, {
    props: {
      data: { title: 'Hello', body: 'World' },
      type: 'test',
      ...props,
    },
    global: {
      stubs,
      provide: {
        write: () => Promise.resolve(''),
        translate: () => Promise.resolve(['']),
        edit,
      },
      plugins: [{
        install() {
          const user = useUserStore()
          user.me = { permission: perms }
          useSchemaStore().content = { test: { fields: defs } }
        }
      }],
    },
  })
}

describe('Fields', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('renders an item for each field', () => {
    mountFields()
    cy.get('.item').should('have.length', 2)
  })

  it('renders field labels', () => {
    mountFields()
    cy.get('.label').should('contain', 'Title')
    cy.get('.label').should('contain', 'Body text')
  })

  it('renders dynamic field components', () => {
    mountFields()
    cy.get('.field-string').should('exist')
    cy.get('.field-text').should('exist')
  })

  it('marks fields containing private files with an info border', () => {
    mountFields({
      fields: {
        public: { type: 'file', label: 'Public' },
        private: { type: 'file', label: 'Private' },
        gallery: { type: 'images', label: 'Gallery' },
      },
      data: {
        public: { id: 'public-file', type: 'file' },
        private: { id: 'private-file', type: 'file' },
        gallery: [
          { id: 'public-file', type: 'file' },
          { id: 'private-image', type: 'file' },
        ],
      },
    }, {}, {
      assets: {
        'public-file': { id: 'public-file', disk: 'public' },
        'private-file': { id: 'private-file', disk: 'private' },
        'private-image': { id: 'private-image', disk: 'private' },
      },
    })

    cy.get('.item.protected').should('have.length', 2)
    cy.get('.item.protected').first().should(($item) => {
      const style = getComputedStyle($item[0])
      const border = style.borderInlineStartColor.match(/\d+/g)?.slice(0, 3)
      const info = style.getPropertyValue('--v-theme-info').match(/\d+/g)?.slice(0, 3)

      expect(border).to.deep.equal(info)
    })
    cy.contains('.item:not(.protected)', 'Public').should('exist')
  })

  it('emits changed file references only in the data', () => {
    const onUpdate = cy.spy()

    mountFields({
      fields: { gallery: { type: 'images', label: 'Gallery' } },
      data: { gallery: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }] },
      'onUpdate:data': onUpdate,
    }).then(({ wrapper }) => {
      const fields = wrapper.findComponent(Fields)

      fields.vm.update('gallery', [{ id: '2', type: 'file' }])

      expect(onUpdate).to.have.been.calledOnceWith({ gallery: [{ id: '2', type: 'file' }] })
      expect(fields.emitted()).not.to.have.property('update:files')
    })
  })

  it('renders a hint below fields not rendering it themselves', () => {
    mountFields({
      fields: {
        title: { type: 'string', label: 'Title', hint: 'Shown by the input' },
        body: { type: 'text', label: 'Body text', hint: 'Main content of the page' },
        secret: { type: 'hidden', hint: 'Never shown' },
      },
    })
    cy.get('.item .v-messages__message').should('have.length', 1)
      .and('contain', 'Main content of the page')
      .and('be.visible')
  })

  it('hides the label for hidden field type', () => {
    mountFields({
      fields: { secret: { type: 'hidden', label: 'Secret' } },
    })
    cy.get('.label').should('not.exist')
  })

  it('does not show translate button in readonly mode', () => {
    mountFields({ readonly: true })
    cy.get('.btn-translate button').should('not.exist')
  })

  it('shows translate button for text fields when not readonly', () => {
    mountFields({}, { 'text:translate': true })
    cy.get('.btn-translate button').should('exist')
  })

  it('shows generate text button with text:write permission', () => {
    mountFields({}, { 'text:write': true })
    cy.get('button.btn-generate').should('exist')
  })

  it('hides generate text button without text:write permission', () => {
    mountFields()
    cy.get('button.btn-generate').should('not.exist')
  })

  it('shows dictate button with audio:transcribe permission', () => {
    mountFields({}, { 'audio:transcribe': true })
    cy.get('button.btn-dictate').should('exist')
  })

  it('hides dictate button without audio:transcribe permission', () => {
    mountFields()
    cy.get('button.btn-dictate').should('not.exist')
  })

  it('adds error class when a field has an error', () => {
    mountFields()
    // Initially no error class
    cy.get('.item.error').should('not.exist')
  })

  function mountTyped(onError, types, type, extra = {}) {
    // a new object would be handled like reloaded data
    const data = { title: 'Hello', body: 'World' }
    const Host = {
      render: () => h(Fields, { data, type: type.value, onError })
    }

    return cy.mount(Host, {
      global: {
        stubs: { ...stubs, ...extra },
        plugins: [{ install() { useSchemaStore().content = types } }],
        provide: {
          write: () => Promise.resolve(''),
          translate: () => Promise.resolve(['']),
        },
      },
    }).then(({ wrapper }) => wrapper.findComponent(Fields).vm.$.proxy)
  }

  // the host passes the data reactively, so the tests can replace it like a parent does
  function mountHost(state, onUpdate) {
    const Host = {
      render: () => h(Fields, { data: state.data, type: 'test', 'onUpdate:data': onUpdate })
    }

    return cy.mount(Host, {
      global: {
        stubs,
        provide: { write: () => Promise.resolve(''), translate: () => Promise.resolve(['']) },
        plugins: [{ install() { useSchemaStore().content = { test: { fields } } } }],
      },
    }).then(({ wrapper }) => wrapper.findComponent(Fields).vm.$.proxy)
  }

  it('drops the errors and changes of fields not used by the new type', () => {
    const onError = cy.spy().as('error')
    const types = { heading: { fields }, text: { fields: { body: fields.body } } }
    const type = ref('heading')

    mountTyped(onError, types, type).then((vm) => {
      vm.errors.title = true
      vm.update('title', 'Changed')
      expect(onError.lastCall.args[0]).to.equal(true)
      expect(('title' in vm.original)).to.equal(true)

      type.value = 'text'

      return nextTick().then(() => {
        expect(onError.lastCall.args[0]).to.equal(false)
        expect(vm.failed).to.equal(false)
        expect(vm.errors).to.deep.equal({})
        expect(('title' in vm.original)).to.equal(false)
        expect(vm.original).to.deep.equal({})
      })
    })
  })

  it('keeps the error of a field used unchanged by the new type', () => {
    const onError = cy.spy().as('error')
    const types = { heading: { fields }, text: { fields: { title: fields.title } } }
    const type = ref('heading')

    mountTyped(onError, types, type).then((vm) => {
      vm.errors.title = true
      vm.update('title', 'Changed')
      const calls = onError.callCount

      type.value = 'text'

      return nextTick().then(() => {
        expect(onError.callCount).to.equal(calls)
        expect(vm.failed).to.equal(true)
        expect(vm.errors).to.deep.equal({ title: true })
        expect(('title' in vm.original)).to.equal(false)
      })
    })
  })

  it('reports the error again if the data is replaced', () => {
    const onError = cy.spy().as('error')
    const data = ref({ title: 'Too long' })
    // like the real fields, the error is only reported if it changes
    const String = { emits: ['error'], mounted() { this.$emit('error', true) }, render: () => h('div') }

    cy.mount({ render: () => h(Fields, { data: data.value, schema: { title: fields.title }, onError }) }, {
      global: { stubs: { ...stubs, String }, provide: { write: () => Promise.resolve(''), translate: () => Promise.resolve(['']) } }
    })
    cy.get('@error').should('have.been.calledWith', true).then(() => {
      onError.resetHistory()
      data.value = { title: 'Still too long' }
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('uses the state reported by fields remounted for the new type', () => {
    const onError = cy.spy().as('error')
    const types = { heading: { fields }, text: { fields: { title: { type: 'number', label: 'Title' } } } }
    const type = ref('heading')
    const remounted = {
      emits: ['error'],
      created() { this.$emit('error', false) },
      render: () => h('div', { class: 'field-number' })
    }

    mountTyped(onError, types, type, { Number: remounted }).then((vm) => {
      vm.errors.title = true

      type.value = 'text'

      return nextTick().then(() => {
        expect(onError.lastCall.args[0]).to.equal(false)
        expect(vm.failed).to.equal(false)
        expect(vm.errors).to.deep.equal({ title: false })
      })
    })
  })

  it('immutably updates an items field when the data object is frozen', () => {
    const data = Object.freeze({
      cards: [{ position: 'start' }],
    })
    const onUpdate = cy.spy().as('updateData')

    mountFields({
      fields: { cards: { type: 'items', label: 'Footer cards' } },
      data,
      'onUpdate:data': onUpdate,
    }).then(({ wrapper }) => {
      wrapper.findComponent(Fields).vm.update('cards', [...data.cards, { position: 'end' }])

      expect(onUpdate).to.have.been.calledOnce
      expect(onUpdate.firstCall.args[0]).to.deep.equal({
        cards: [{ position: 'start' }, { position: 'end' }],
      })
      expect(onUpdate.firstCall.args[0]).not.to.equal(data)
      expect(data.cards).to.deep.equal([{ position: 'start' }])
    })
  })

  it('keeps changes emitted in the same tick before the data is passed back', () => {
    const onUpdate = cy.spy().as('updateData')
    const state = reactive({ data: { title: 'Hello', body: 'World' } })

    mountHost(state, onUpdate).then((vm) => {
      vm.update('title', 'New')
      vm.update('body', 'Text')

      expect(onUpdate.secondCall.args[0]).to.deep.equal({ title: 'New', body: 'Text' })
      expect(vm.original).to.deep.equal({ title: 'Hello', body: 'World' })

      state.data = { title: 'Other', body: 'Text' }

      return nextTick().then(() => {
        vm.update('body', 'Last')
        expect(onUpdate.thirdCall.args[0]).to.deep.equal({ title: 'Other', body: 'Last' })
      })
    })
  })

  it('ignores late changes of the fields after unmounting', () => {
    const onUpdate = cy.spy().as('updateData')

    mountFields({ 'onUpdate:data': onUpdate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(Fields).vm

      vm.update('title', 'New')
      onUpdate.resetHistory()
      wrapper.unmount()

      vm.update('body', 'Late')
      vm.resetField('title')

      expect(onUpdate).not.to.have.been.called
    })
  })

  it('applies the values flushed by the fields while unmounting', () => {
    const onUpdate = cy.spy().as('updateData')
    const Text = {
      emits: ['update:modelValue'],
      beforeUnmount() { this.$emit('update:modelValue', 'Flushed') },
      render() { return h('input', { class: 'field-text' }) }
    }

    cy.mount(Fields, {
      props: { data: { title: 'Hello', body: 'World' }, type: 'test', 'onUpdate:data': onUpdate },
      global: {
        stubs: { ...stubs, Text },
        provide: { write: () => Promise.resolve(''), translate: () => Promise.resolve(['']) },
        plugins: [{ install() { useSchemaStore().content = { test: { fields } } } }],
      },
    }).then(({ wrapper }) => {
      wrapper.unmount()
      expect(onUpdate).to.have.been.calledOnceWith({ title: 'Hello', body: 'Flushed' })
    })
  })

  it('resets the values to revert to if the data is replaced', () => {
    const onUpdate = cy.spy().as('updateData')
    const state = reactive({ data: { title: 'Hello', body: 'World' } })

    mountHost(state, onUpdate).then((vm) => {
      vm.update('title', 'New')

      // the emitted data passed back keeps the changes
      state.data = onUpdate.lastCall.args[0]

      return nextTick().then(() => {
        expect(vm.original).to.deep.equal({ title: 'Hello' })

        // e.g. reloaded or saved data
        state.data = { title: 'Saved', body: 'World' }
        return nextTick()
      }).then(() => {
        expect(vm.original).to.deep.equal({})

        vm.resetField('title')
        expect(onUpdate).to.have.been.calledOnce
      })
    })
  })

  it('passes a stable context with the current data, so other fields are not rendered again', () => {
    let renders = 0
    const Title = {
      props: ['context', 'modelValue'],
      render() {
        renders++
        return h('div', { class: 'field-string' })
      }
    }
    const state = reactive({ data: { title: 'Hello', body: 'World' } })
    const Host = { render: () => h(Fields, { data: state.data, type: 'test' }) }

    cy.mount(Host, {
      global: {
        stubs: { ...stubs, String: Title },
        provide: { write: () => Promise.resolve(''), translate: () => Promise.resolve(['']) },
        plugins: [{ install() { useSchemaStore().content = { test: { fields } } } }],
      },
    }).then(({ wrapper }) => {
      const field = wrapper.findComponent(Title)
      const context = field.props('context')
      const count = renders

      expect(JSON.stringify(context)).to.equal('{"title":"Hello","body":"World"}')

      state.data = { title: 'Hello', body: 'Changed' }

      return nextTick().then(() => {
        expect(renders).to.equal(count)
        expect(field.props('context')).to.equal(context)
        expect(context.body).to.equal('Changed')
        expect({ ...context }).to.deep.equal({ title: 'Hello', body: 'Changed' })
      })
    })
  })

  it('stores the selected relationship next to its URL', () => {
    const onUpdate = cy.spy().as('updateData')

    mountFields({
      fields: { link: { type: 'url', label: 'Link', rel: true } },
      data: { link: 'https://example.com', 'link-rel': '' },
      'onUpdate:data': onUpdate,
    })

    cy.get('.field-url').click()
    cy.get('@updateData').should('have.been.calledOnceWith', {
      link: 'https://example.com',
      'link-rel': 'nofollow',
    })
  })
})
