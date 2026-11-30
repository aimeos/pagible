import { h, isReactive } from 'vue'
import VirtualList from 'vue-virtual-sortable'
import ItemsField from '../../../js/fields/Items.vue'
import { useUserStore, useClipboardStore } from '../../../js/stores'

const itemConfig = {
  item: {
    title: { type: 'string', label: 'Title' },
    text: { type: 'plaintext', label: 'Text' }
  }
}

const identityConfig = {
  identity: 'id',
  item: {
    title: { type: 'string', label: 'Title' },
    prices: {
      type: 'items',
      identity: 'id',
      item: {
        amount: { type: 'string', label: 'Amount' }
      }
    }
  }
}

function mountItems(props = {}, perms = {}, stubs = {}) {
  return cy
    .mount(ItemsField, {
      props: { config: {}, ...props },
      global: { stubs }
    })
    .then((mounted) => {
      const user = useUserStore()
      user.me = { permission: perms }
      return mounted
    })
}

function mountScrollable(items, style = {}) {
  const Host = {
    render() {
      return h('div', { class: 'scroll', style }, [
        h(ItemsField, { modelValue: items, config: itemConfig })
      ])
    }
  }

  return cy.mount(Host)
}

describe('Items', () => {
  it('renders expansion panels container', () => {
    mountItems({ modelValue: [{ title: 'First' }], config: itemConfig })
    cy.get('.v-expansion-panels').should('exist')
  })

  it('renders one panel per item without configured identities', () => {
    mountItems({
      modelValue: [{ title: 'First' }, { title: 'Second' }],
      config: { ...itemConfig, identity: undefined }
    })
    cy.get('.v-expansion-panel').should('have.length', 2)
  })

  it('virtualizes large item lists', () => {
    const items = Array.from({ length: 100 }, (_, idx) => ({ title: `Item ${idx}` }))

    mountItems({ modelValue: items, config: itemConfig })
    cy.get('.v-expansion-panel').its('length').should('be.lessThan', items.length)
    cy.contains('.element-title', 'Item 0').should('exist')
    cy.contains('.element-title', 'Item 99').should('not.exist')
  })

  it('uses the surrounding scroller and reveals an item added at the virtual boundary', () => {
    const items = Array.from({ length: 30 }, (_, idx) => ({ title: `Item ${idx}` }))

    mountScrollable(items, { height: '320px', overflowY: 'auto' }).then(({ wrapper }) => {
      const field = wrapper.findComponent(ItemsField)
      const list = wrapper.findComponent(VirtualList)

      expect(list.props('scroller')).to.equal(wrapper.find('.scroll').element)
      expect(list.element.style.overflow).to.equal('')

      cy.wrap(wrapper.find('.scroll').element)
        .scrollTo('bottom')
        .then(() => {
          field.vm.add()
          field.vm.items.at(-1).title = 'New item'
        })
    })

    cy.contains('.element-title', 'New item').should('be.visible')
  })

  it('locks the horizontal axis when sorting items vertically', () => {
    const items = [{ title: 'First' }, { title: 'Second' }]
    const onUpdate = cy.spy().as('update')

    mountItems({ modelValue: items, config: itemConfig, 'onUpdate:modelValue': onUpdate })
      .then(({ wrapper }) => {
        const list = wrapper.findComponent(VirtualList)

        expect(list.props('lockAxis')).to.equal('x')
        list.vm.$emit('update:modelValue', [items[1], items[0]])
      })

    cy.get('@update').should((spy) => {
      expect(spy.lastCall.args[0].map((item) => item.title)).to.deep.equal(['Second', 'First'])
    })
  })

  it('passes a raw copy to the virtual list which changes only if items are added or removed', () => {
    mountItems({ modelValue: [{ title: 'First' }, { title: 'Second' }], config: itemConfig }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm.$.proxy
      const list = () => wrapper.findComponent(VirtualList).props('modelValue')
      const first = list()

      expect(isReactive(first)).to.equal(false)
      expect(isReactive(first[0])).to.equal(true)

      vm.items[0].title = 'Changed'

      return vm.$nextTick().then(() => {
        expect(list()).to.equal(first)
        expect(wrapper.text()).to.contain('Changed')
        vm.add()
        return vm.$nextTick()
      }).then(() => {
        expect(list()).not.to.equal(first)
        expect(list()).to.have.length(3)
        vm.remove(0)
        return vm.$nextTick()
      }).then(() => {
        expect(list().map((item) => item.title)).to.deep.equal(['Second', undefined])
      })
    })
  })

  it('shows item title in panel header', () => {
    mountItems({
      modelValue: [{ title: 'My Item' }],
      config: itemConfig
    })
    cy.contains('.element-title', 'My Item').should('exist')
  })

  it('falls back to other fields for title when title is empty', () => {
    mountItems({
      modelValue: [{ text: 'Some text content' }],
      config: itemConfig
    })
    cy.contains('.element-title', 'Some text content').should('exist')
  })

  it('shows the "Add element" button when not readonly', () => {
    mountItems({ modelValue: [], config: {} })
    cy.get('button.btn-add').should('exist')
  })

  it('hides "Add element" button in readonly mode', () => {
    mountItems({ modelValue: [], config: {}, readonly: true })
    cy.get('button.btn-add').should('not.exist')
  })

  it('hides "Add element" when at config.max items', () => {
    mountItems({
      modelValue: [{ title: 'A' }, { title: 'B' }],
      config: { ...itemConfig, max: 2 }
    })
    cy.get('button.btn-add').should('not.exist')
  })

  it('shows "Add element" when below config.max', () => {
    mountItems({
      modelValue: [{ title: 'A' }],
      config: { ...itemConfig, max: 3 }
    })
    cy.get('button.btn-add').should('exist')
  })

  it('emits update:modelValue when add is clicked', () => {
    const onUpdate = cy.spy().as('update')
    mountItems({
      modelValue: [{ title: 'Existing' }],
      config: itemConfig,
      'onUpdate:modelValue': onUpdate
    })
    cy.get('button.btn-add').click()
    cy.get('@update').should('have.been.called')
  })

  it('keeps the panel open and the input focused while typing without identities', () => {
    const input = {
      props: ['modelValue'],
      emits: ['update:modelValue'],
      render() {
        return h('input', {
          class: 'nested-input',
          value: this.modelValue,
          onInput: e => this.$emit('update:modelValue', e.target.value)
        })
      }
    }

    mountItems({ modelValue: [{ title: 'First' }], config: itemConfig }, {}, { String: input })
    cy.get('.v-expansion-panel-title').first().click()
    cy.get('.v-expansion-panel--active .nested-input').first().as('input').type('abc')
    cy.get('.v-expansion-panel--active').should('have.length', 1)
    cy.get('@input').should('have.value', 'Firstabc').and('have.focus')
  })

  it('generates an identity when an item is added', () => {
    const onUpdate = cy.spy().as('update')
    mountItems({
      modelValue: [],
      config: identityConfig,
      'onUpdate:modelValue': onUpdate
    })
    cy.get('button.btn-add').click()
    cy.get('.v-expansion-panel--active').should('exist')
    cy.get('@update').should((spy) => {
      expect(spy.lastCall.args[0][0].id).to.match(/^[A-Za-z][A-Za-z0-9_-]{5}$/)
    })
  })

  it('generates missing nested identities', () => {
    mountItems({
      modelValue: [{ title: 'First', prices: [{ amount: '10.00' }] }],
      config: identityConfig
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm
      expect(vm.items[0].id).to.match(/^[A-Za-z][A-Za-z0-9_-]{5}$/)
      expect(vm.items[0].prices[0].id).to.match(/^[A-Za-z][A-Za-z0-9_-]{5}$/)
    })
  })

  it('regenerates nested identities on copy and consumes them on paste', () => {
    const original = {
      id: 'package-1',
      title: 'First',
      prices: [{ id: 'price-1', amount: '10.00' }]
    }

    mountItems({
      modelValue: [original],
      config: identityConfig
    }).then(({ wrapper }) => {
      const clipboard = useClipboardStore()
      const vm = wrapper.findComponent(ItemsField).vm
      vm.copy(0)

      const copied = clipboard.get('items-content')
      expect(copied.id).not.to.equal(original.id)
      expect(copied.prices[0].id).not.to.equal(original.prices[0].id)

      vm.paste()

      expect(vm.items[1]).to.deep.equal(copied)
      expect(clipboard.get('items-content')).to.equal(null)
    })
  })

  it('preserves identities when an item is cut and pasted', () => {
    const original = {
      id: 'package-1',
      title: 'First',
      prices: [{ id: 'price-1', amount: '10.00' }]
    }

    mountItems({
      modelValue: [original],
      config: identityConfig
    }).then(({ wrapper }) => {
      const clipboard = useClipboardStore()
      const vm = wrapper.findComponent(ItemsField).vm
      vm.cut(0)
      vm.paste()

      expect(vm.items[0].id).to.equal('package-1')
      expect(vm.items[0].prices[0].id).to.equal('price-1')
      expect(clipboard.get('items-content')).to.equal(null)
    })
  })

  it('adds missing identities to pasted items and opens their panels', () => {
    mountItems({
      modelValue: [{ id: 'package-1', title: 'First' }],
      config: identityConfig
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm
      useClipboardStore().set('items-content', { title: 'Pasted', prices: [{ amount: '5.00' }] })

      vm.paste()

      expect(vm.items[1].id).to.match(/^[A-Za-z][A-Za-z0-9_-]{5}$/)
      expect(vm.items[1].prices[0].id).to.match(/^[A-Za-z][A-Za-z0-9_-]{5}$/)
      expect(vm.panel).to.include(vm.items[1].id)
    })
    cy.contains('.v-expansion-panel--active', 'Pasted').should('exist')
  })

  it('ignores updates of nested fields in readonly mode', () => {
    const onUpdate = cy.spy().as('update')

    mountItems({
      modelValue: [{ title: 'First' }],
      config: itemConfig,
      readonly: true,
      'onUpdate:modelValue': onUpdate
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm

      vm.update(vm.items[0], 'title', 'Changed')

      expect(vm.items[0].title).to.equal('First')
      expect(onUpdate).not.to.have.been.called
    })
  })

  it('updates the changed item even if its position changed', () => {
    const onUpdate = cy.spy()

    mountItems({
      modelValue: [{ title: 'First' }, { title: 'Second' }],
      config: itemConfig,
      'onUpdate:modelValue': onUpdate
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm
      const item = vm.items[1]

      vm.move({ altKey: true, key: 'ArrowUp', preventDefault() {}, stopPropagation() {}, currentTarget: { focus() {} } }, 1)
      // the same rendered item changes twice before the next render
      vm.update(item, 'title', 'Changed')
      vm.update(item, 'text', 'Text')

      expect(onUpdate.lastCall.args[0]).to.deep.equal([{ title: 'Changed', text: 'Text' }, { title: 'First' }])
    })
  })

  it('ignores values flushed by the fields of a removed item', () => {
    const onUpdate = cy.spy()
    const flushing = {
      props: ['modelValue'],
      emits: ['update:modelValue'],
      beforeUnmount() { this.$emit('update:modelValue', 'Flushed') },
      render() { return h('div', { class: 'flushing' }, this.modelValue) }
    }

    let vm

    mountItems({
      modelValue: [{ title: 'First' }, { title: 'Second' }],
      config: { item: { title: { type: 'string', label: 'Title' } } },
      'onUpdate:modelValue': onUpdate
    }, {}, { String: flushing }).then(({ wrapper }) => {
      vm = wrapper.findComponent(ItemsField).vm
      vm.panel = [vm.itemKey(vm.items[0])]
    })

    cy.contains('.flushing', 'First').then(() => vm.remove(0))
    cy.contains('.element-title', 'First').should('not.exist').then(() => {
      expect(vm.items).to.deep.equal([{ title: 'Second' }])
      expect(onUpdate.lastCall.args[0]).to.deep.equal([{ title: 'Second' }])
    })
  })

  it('uses a separate drag group for each items field', () => {
    const Host = {
      render() {
        return h('div', { class: 'scroll' }, [
          h(ItemsField, { modelValue: [{ title: 'A' }], config: itemConfig }),
          h(ItemsField, { modelValue: [{ title: 'B' }], config: itemConfig })
        ])
      }
    }

    cy.mount(Host).as('host')
    cy.get('.v-expansion-panel').should('have.length', 2)
    cy.get('@host').then(({ wrapper }) => {
      const groups = wrapper.findAllComponents(VirtualList).map((list) => list.props('group'))

      expect(groups).to.have.length(2)
      expect(groups[0]).to.be.a('string').and.not.equal(groups[1])
    })
  })

  it('keeps a cut item if it is too large for the clipboard', () => {
    mountItems({
      modelValue: [{ title: 'First' }],
      config: itemConfig
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm
      const put = cy.stub(useClipboardStore(), 'put').returns(false)

      vm.cut(0)

      expect(vm.items).to.have.length(1)
      expect(put).to.have.been.calledWith('items-content')
    })
  })

  it('neither inserts nor pastes items at config.max', () => {
    mountItems({
      modelValue: [{ title: 'A' }, { title: 'B' }],
      config: { ...itemConfig, max: 2 }
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm
      useClipboardStore().set('items-content', { title: 'C' })

      vm.insert(0)
      vm.paste()

      expect(vm.items).to.have.length(2)
      expect(vm.actions.some((action) => action.group === 'add')).to.equal(false)
    })
  })

  it('emits error:false for no items if not required', () => {
    const onError = cy.spy().as('error')
    mountItems({ modelValue: [], config: {}, onError })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true for no items if config.required is set', () => {
    const onError = cy.spy().as('error')
    mountItems({ modelValue: [], config: { required: true }, onError })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when required items exist', () => {
    const onError = cy.spy().as('error')
    mountItems({
      modelValue: [{ title: 'Item' }],
      config: { required: true },
      onError
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when items below config.min', () => {
    const onError = cy.spy().as('error')
    mountItems({
      modelValue: [{ title: 'One' }],
      config: { min: 3 },
      onError
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when items meet config.min', () => {
    const onError = cy.spy().as('error')
    mountItems({
      modelValue: [{ title: 'A' }, { title: 'B' }, { title: 'C' }],
      config: { min: 3 },
      onError
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when items exceed config.max', () => {
    const onError = cy.spy().as('error')
    mountItems({
      modelValue: [{ title: 'A' }, { title: 'B' }, { title: 'C' }],
      config: { max: 2 },
      onError
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('uses config.default when modelValue is not an array', () => {
    const onUpdate = cy.spy().as('update')
    mountItems({
      modelValue: null,
      config: { default: [{ title: 'Default' }] },
      'onUpdate:modelValue': onUpdate
    })
    cy.contains('.element-title', 'Default').should('exist')
  })

  it('shows action menu buttons on panels when not readonly', () => {
    mountItems({
      modelValue: [{ title: 'Item' }],
      config: itemConfig
    })
    cy.get('.v-expansion-panel .btn-actions button').should('exist')
  })

  it('runs the actions of the item menu and offers pasting after copying', () => {
    const onUpdate = cy.spy()

    mountItems({
      modelValue: [{ title: 'First' }, { title: 'Second' }],
      config: itemConfig,
      'onUpdate:modelValue': onUpdate
    })
    cy.then(() => useClipboardStore().set('items-content', null))

    cy.get('.v-expansion-panel .btn-actions button').eq(1).click()
    cy.get('.v-overlay--active .action-paste-before').should('not.exist')
    cy.get('.v-overlay--active .v-divider').should('have.length', 1)
    cy.get('.v-overlay--active .action-copy').click()

    cy.get('.v-expansion-panel .btn-actions button').eq(0).click()
    cy.get('.v-overlay--active .action-paste-before').click()
    cy.then(() => {
      expect(onUpdate.lastCall.args[0].map((item) => item.title)).to.deep.equal(['Second', 'First', 'Second'])
    })
  })

  it('hides action menu buttons in readonly mode', () => {
    mountItems({
      modelValue: [{ title: 'Item' }],
      config: itemConfig,
      readonly: true
    })
    cy.get('.v-expansion-panel .btn-actions button').should('not.exist')
  })

  it('renders field labels from config', () => {
    mountItems({
      modelValue: [{ title: 'Test' }],
      config: itemConfig
    })
    cy.get('.v-expansion-panel-title').first().click()
    cy.contains('.label', 'Title').should('exist')
    cy.contains('.label', 'Text').should('exist')
  })

  it('hides the label of hidden sub-fields and names the inputs', () => {
    const stubs = {
      String: { render() { return h('input', { class: 'field-string' }) } },
      Hidden: { render() { return h('input', { class: 'field-hidden', type: 'hidden' }) } }
    }

    mountItems({
      modelValue: [{ title: 'Test', secret: 'x' }],
      config: { item: { title: { type: 'string', label: 'Title' }, secret: { type: 'hidden', label: 'Secret' } } }
    }, {}, stubs)

    cy.get('.v-expansion-panel-title').first().click()
    cy.get('.label').should('have.length', 1).and('contain', 'Title')
    cy.get('.field-string').should('have.attr', 'aria-label', 'Title')
    cy.get('.field-hidden').should('exist')
  })

  it('stores a selected relationship next to a nested URL', () => {
    const onUpdate = cy.spy().as('update')
    const Url = {
      props: ['rel'],
      emits: ['update:rel'],
      render() {
        return h('button', {
          class: 'field-url',
          onClick: () => this.$emit('update:rel', 'sponsored')
        }, this.rel || 'none')
      }
    }

    mountItems({
      modelValue: [{ url: 'https://example.com', 'url-rel': '' }],
      config: { item: { url: { type: 'url', label: 'Link', rel: true } } },
      'onUpdate:modelValue': onUpdate,
    }, {}, { Url })

    cy.get('.v-expansion-panel-title').click()
    cy.get('.field-url').click()
    cy.get('@update').should((spy) => {
      expect(spy.lastCall.args[0][0]['url-rel']).to.equal('sponsored')
    })
  })

  it('emits the file references of removed and pasted items in the value', () => {
    const onUpdate = cy.spy()
    const image = { id: 'file-1', type: 'file' }

    mountItems({
      modelValue: [{ title: 'First', image }, { title: 'Second' }],
      config: { item: { title: { type: 'string' }, image: { type: 'image' } } },
      'onUpdate:modelValue': onUpdate
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ItemsField).vm

      vm.cut(0)
      expect(onUpdate.lastCall.args[0]).to.deep.equal([{ title: 'Second' }])

      vm.paste()
      expect(onUpdate.lastCall.args[0]).to.deep.equal([{ title: 'Second' }, { title: 'First', image }])

      vm.remove(1)
      expect(onUpdate.lastCall.args[0]).to.deep.equal([{ title: 'Second' }])
    })
  })

  it('includes errors of nested fields and drops them for removed items', () => {
    const onError = cy.spy().as('error')
    const invalid = {
      emits: ['error'],
      mounted() { this.$emit('error', true) },
      render: () => h('div', { class: 'nested-string' })
    }

    let vm

    mountItems({ modelValue: [{ id: 'a', title: 'One' }], config: { identity: 'id', item: { title: { type: 'string' } } }, onError }, {}, { String: invalid })
      .then(({ wrapper }) => {
        vm = wrapper.findComponent(ItemsField).vm
        vm.panel = [vm.itemKey(vm.items[0])]
      })

    cy.get('.nested-string').should('exist')
    cy.get('@error').should('have.been.calledWith', true)
      .then(() => {
        onError.resetHistory()
      })

    cy.get('.items').then(() => {
      vm.remove(0)
      expect(Object.keys(vm.errors)).to.have.length(0)
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('applies AI results of nested text fields', () => {
    const write = cy.stub().resolves('Generated')

    cy.mount(ItemsField, {
      props: { modelValue: [{ id: 'a', title: 'One' }], config: { identity: 'id', item: { title: { type: 'string' } } } },
      global: {
        stubs: { String: { render: () => h('div') } },
        provide: { write, translate: () => Promise.resolve(['']) }
      }
    }).then(({ wrapper }) => {
      useUserStore().me = { permission: { 'text:write': true } }
      const vm = wrapper.findComponent(ItemsField).vm
      vm.panel = [vm.itemKey(vm.items[0])]
    })

    cy.get('button.btn-generate').click()
    cy.wrap(write).should('have.been.calledWith', 'One')
    cy.get('.element-title').should('contain', 'Generated')
  })
})
