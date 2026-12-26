import { h, isReactive, reactive } from 'vue'
import VirtualList from 'vue-virtual-sortable'
import PageDetailContentList from '../../../js/components/PageDetailContentList.vue'
import { close, modal } from '../../../js/modal'
import { useUserStore, useSchemaStore } from '../../../js/stores'

const stubs = {
  Fields: { render: () => h('div', { class: 'fields-stub', style: { height: '300px' } }) },
}

const schemas = {
  content: {
    heading: { fields: { title: { type: 'string', label: 'Title' } } },
    text: { fields: { text: { type: 'text', label: 'Text' } } },
  },
}

const content = [
  { id: 'c1', type: 'heading', group: 'main', data: { title: 'Hello' } },
  { id: 'c2', type: 'text', group: 'main', data: { text: 'World' } },
]

function contentItems(length) {
  return Array.from({ length }, (_, idx) => ({
    id: `c${idx}`,
    type: 'heading',
    group: 'main',
    data: { title: `Item ${idx}` },
  }))
}

function setupSchemaPlugin() {
  return {
    install() {
      const store = useSchemaStore()
      Object.assign(store, schemas)
    },
  }
}

function globalOptions(apollo = {}) {
  return {
    stubs,
    plugins: [setupSchemaPlugin()],
    mocks: {
      $apollo: {
        mutate: () => Promise.resolve({ data: {} }),
        cache: { evict() {}, gc() {} },
        ...apollo,
      },
    },
  }
}

// owns the content like the page detail view and provides the edit context to the list
function host(props = {}, scroll = false) {
  const { content: list, assets, elements, onChange, ...rest } = props

  return {
    provide() {
      return {
        edit: {
          get assets() { return this.owner.assets },
          get elements() { return this.owner.elements },
          owner: this,
          addAssets: (items) => this.addAssets(items),
          addElements: (items) => this.addElements(items),
          change: (key) => onChange?.(key),
          insert: (...args) => this.insert(...args),
          patch: (entry, values) => Object.assign(entry, values),
          remove: (entry) => this.remove(entry),
          retype: (entry, type) => {
            Object.assign(entry, { type, _changed: true, _error: undefined })
            onChange?.('content')
          },
          // same as the edit context of the detail views
          update: (entry, values, key = 'content') => {
            Object.assign(entry, values, { _changed: true })
            onChange?.(key)
          },
        },
      }
    },

    computed: {
      // the content operations of the page work on the item
      item() {
        return { content: this.content }
      },
    },

    methods: {
      // same as addRaw() of the detail views
      addAssets(items) {
        this.assets = { ...this.assets, ...Object.fromEntries([].concat(items).map((item) => [item.id, item])) }
      },

      addElements(items) {
        this.elements = { ...this.elements, ...Object.fromEntries([].concat(items).map((item) => [item.id, item])) }
      },

      contentUpdated(list) {
        this.content = list
        onChange?.('content')
      },

      // same as PageDetail.insert()
      insert(item, near = null, pos = 0, group = 'main') {
        const entry = item.id
          ? { id: 'new-' + item.id, group, type: 'reference', refid: item.id, _changed: true }
          : { id: 'new-' + this.content.length, group, type: item.type, data: {}, _changed: true }

        if (item.id) {
          this.addAssets(item.files || [])
          this.addElements(item)
        }

        const list = [...this.content]
        let idx = near ? list.indexOf(near) : -1

        if (idx === -1) {
          idx = list.findLastIndex((el) => (el.group || 'main') === group)
          idx = idx === -1 ? list.length : idx + 1
        } else {
          idx += pos
        }

        list.splice(idx, 0, entry)
        this.contentUpdated(list)
        return this.content[idx]
      },

      // same as PageDetail.remove()
      remove(entry) {
        const list = this.content.filter((el) => el !== entry)
        if (list.length === this.content.length) return false
        this.contentUpdated(list)
        return true
      },
    },

    data: () => ({
      assets: assets ?? {},
      content: list ?? content.map((c) => ({ ...c, data: { ...c.data } })),
      elements: elements ?? {},
    }),

    render() {
      const node = h(PageDetailContentList, {
        item: { id: '1', lang: 'en' },
        ...rest,
        content: this.content,
        'onUpdate:content': (value) => {
          this.content = value
          rest['onUpdate:content']?.(value)
        },
      })

      return scroll ? h('div', { class: 'scroll', style: { height: '320px', overflowY: 'auto' } }, [node]) : node
    },
  }
}

function mountList(props = {}, perms = {}, apollo = {}) {
  return cy.mount(host(props), { global: globalOptions(apollo) }).then(({ wrapper }) => {
    const user = useUserStore()
    user.me = { permission: perms }

    const vm = wrapper.findComponent(PageDetailContentList).vm
    return { wrapper, owner: vm.$parent, vm }
  })
}

function mountScrollable(content) {
  return cy.mount(host({ content }, true), { global: globalOptions() })
}

function select(vm, ...indexes) {
  indexes.forEach((idx) => vm.select(vm.content[idx]))
}

describe('PageDetailContentList', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('renders the component', () => {
    mountList()
    cy.get('.v-expansion-panels').should('exist')
  })

  it('opens the first invalid element', () => {
    mountList({}, { 'page:view': true, 'page:save': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailContentList).vm
      vm.$parent.content[1]._error = true

      return vm.showError().then(() => {
        expect(vm.panel).to.include('c2')
      })
    })
  })

  it('counts the entries in the side panel only while the list is visible', () => {
    mountList().then(({ vm, owner }) => {
      vm.store(true) // reported by v-visible in the app
      cy.spy(vm.side, 'count').as('count')

      cy.then(() => { owner.content[0]._changed = true })
      cy.get('@count').should('have.been.calledOnce')

      cy.then(() => {
        vm.store(false)
        owner.content[1]._changed = true
      })
      cy.wait(300)
      cy.get('@count').should('have.been.calledOnce')
    })
  })

  it('sends field changes to the owner without changing the content itself', () => {
    const onChange = cy.spy()
    const onUpdate = cy.spy()

    mountList({ onChange, 'onUpdate:content': onUpdate }, { 'page:save': true }).then(({ owner, vm }) => {
      const entry = owner.content[0]

      vm.update(entry, { data: { title: 'Changed' } })

      expect(owner.content[0]).to.equal(entry)
      expect(entry).to.deep.include({ data: { title: 'Changed' }, _changed: true, group: 'main' })
      expect(onChange).to.have.been.calledOnce
      expect(onUpdate).not.to.have.been.called
    })
  })

  it('renders expansion panels for each content element', () => {
    mountList()
    cy.get('.v-expansion-panel').should('have.length', 2)
  })

  it('virtualizes large content lists', () => {
    const items = contentItems(100)

    mountList({ content: items })
    cy.get('.v-expansion-panel').its('length').should('be.lessThan', items.length)
    cy.contains('.element-title', 'Item 0').should('exist')
    cy.contains('.element-title', 'Item 99').should('not.exist')
  })

  it('keeps the scroll height stable with an expanded virtual item', () => {
    const items = contentItems(100)
    const style = document.createElement('style')

    // rows as high as in the admin (js/assets/base.css), the size the list estimates for unmeasured rows,
    // and no animated title height which would change the measured height after the baseline is taken
    style.textContent = '.v-expansion-panel-title { padding: 0; transition: none }'
      + ' .v-expansion-panel--active > .v-expansion-panel-title { min-height: 48px }'
    document.head.appendChild(style)
    cy.once('test:after:run', () => style.remove())

    mountScrollable(items)
    cy.get('.v-expansion-panel-title').first().click()
    cy.get('.v-expansion-panel--active').should(($panel) => {
      expect($panel.height()).to.be.greaterThan(350)
    })
    cy.get('.scroll').then(($scroll) => {
      const height = $scroll[0].scrollHeight

      cy.wrap($scroll).scrollTo('bottom')
      cy.contains('.element-title', 'Item 99').should('be.visible')
      cy.wrap($scroll).should(($element) => {
        expect($element[0].scrollHeight).to.be.closeTo(height, 1)
      })
    })
  })

  it('shows filtered matches outside the virtual window and restores the list when cleared', () => {
    const items = contentItems(100)
    let field

    mountScrollable(items).then(({ wrapper }) => {
      field = wrapper.findComponent(PageDetailContentList)
      field.vm.search('Item 99')
    })

    cy.contains('.element-title', 'Item 99').should('be.visible')
    cy.contains('.element-title', 'Item 0').should('not.exist')
    cy.then(() => field.vm.search(''))
    cy.contains('.element-title', 'Item 0').should('be.visible')
    cy.contains('.element-title', 'Item 99').should('not.exist')
  })

  it('passes only the shown entries to the virtual list and keeps it virtual', () => {
    const items = contentItems(100).map((el, idx) => ({ ...el, data: { title: `${idx % 5 ? 'Match' : 'Other'} ${idx}` } }))
    let list, uid

    mountScrollable(items).then(({ wrapper }) => {
      list = () => wrapper.findComponent(VirtualList)
      uid = list().vm.$.uid
      wrapper.findComponent(PageDetailContentList).vm.search('Match')
    })

    cy.contains('.element-title', 'Other 0').should('not.exist')
    cy.contains('.element-title', 'Match 1').should('be.visible')
    cy.get('.v-expansion-panel').its('length').should('be.lessThan', 80)
    cy.then(() => {
      expect(list().props('modelValue')).to.have.length(80)
      expect(list().props('modelValue').every((el) => el.data.title.startsWith('Match'))).to.equal(true)
      expect(list().props('keeps')).to.equal(30)
      expect(list().vm.$.uid).to.equal(uid)
    })
  })

  it('passes a raw copy to the virtual list which changes only if entries are added or removed', () => {
    let list, first

    mountList({}, { 'page:save': true }).then(({ wrapper, owner, vm }) => {
      list = () => wrapper.findComponent(VirtualList).props('modelValue')

      // the first change marks the entry as changed, which the side panel filters use
      vm.update(owner.content[0], { data: { title: 'Changed' } })

      return vm.$nextTick().then(() => {
        first = list()

        expect(isReactive(first)).to.equal(false)
        expect(isReactive(first[0])).to.equal(true)
        expect(first.map((el) => el.id)).to.deep.equal(['c1', 'c2'])

        vm.update(owner.content[0], { data: { title: 'Changed again' } })
        owner.content[1].data.text = 'Nested'
        // a changed state of a shown entry recomputes the rows but keeps the array
        owner.content[1]._error = true
        return vm.$nextTick()
      }).then(() => {
        expect(list()).to.equal(first)
        expect(wrapper.text()).to.contain('Changed again')
        vm.$.proxy.add({ type: 'text' }, null)
        return vm.$nextTick()
      }).then(() => {
        expect(list()).not.to.equal(first)
        expect(list()).to.have.length(3)
        vm.$.proxy.remove(0)
        return vm.$nextTick()
      }).then(() => {
        expect(list().map((el) => el.id)).to.deep.equal(['c2', 'new-2'])
      })
    })
  })

  it('moves a dropped entry next to its shown neighbours while filtered', () => {
    const onUpdate = cy.spy().as('update')

    mountList({ 'onUpdate:content': onUpdate, content: contentItems(5) }, { 'page:save': true }).then(({ wrapper, owner, vm }) => {
      const list = wrapper.findComponent(VirtualList)
      const drop = (from, to) => {
        const rows = [...list.props('modelValue')]
        const item = rows.splice(from, 1)[0]

        rows.splice(to, 0, item)
        list.vm.$emit('drop', { changed: true, item, oldIndex: from, newIndex: to, list: rows })
      }

      vm.$.proxy.hidden = new Set([owner.content[1], owner.content[3]])

      return vm.$nextTick().then(() => {
        expect(list.props('modelValue').map((el) => el.id)).to.deep.equal(['c0', 'c2', 'c4'])

        drop(2, 0)
        expect(owner.content.map((el) => el.id)).to.deep.equal(['c4', 'c0', 'c1', 'c2', 'c3'])
        return vm.$nextTick()
      }).then(() => {
        // the last shown entry follows its new predecessor, the hidden one stays after it
        drop(0, 2)
        expect(owner.content.map((el) => el.id)).to.deep.equal(['c0', 'c1', 'c2', 'c4', 'c3'])
        expect(onUpdate).to.have.been.calledTwice
      })
    })
  })

  it('removes the entry of the action menu while filtered', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ owner, vm }) => {
      vm.$.proxy.hidden = new Set([owner.content[0]])

      return vm.$nextTick().then(() => {
        vm.actions.find((action) => action.key === 'remove').run(owner.content[1])
        expect(owner.content.map((el) => el.id)).to.deep.equal(['c0', 'c2'])
      })
    })

    cy.get('.v-expansion-panel.content').should(($els) => {
      expect([...$els].map((el) => el.dataset.key)).to.deep.equal(['c2'])
    })
  })

  it('uses the surrounding scroller and reveals newly added virtual items', () => {
    const items = contentItems(30)

    mountScrollable(items).then(({ wrapper }) => {
      const field = wrapper.findComponent(PageDetailContentList)
      const list = wrapper.findComponent(VirtualList)

      expect(list.props('scroller')).to.equal(wrapper.find('.scroll').element)
      expect(list.element.style.overflow).to.equal('')

      cy.wrap(wrapper.find('.scroll').element)
        .scrollTo('bottom')
        .then(() => {
          field.vm.add({ type: 'heading' }, null)
        })
        .then(() => {
          field.vm.content.at(-1).data.title = 'New item'
        })
    })

    cy.contains('.element-title', 'New item').should('be.visible')
  })

  it('locks the horizontal axis when sorting content vertically', () => {
    const onUpdate = cy.spy().as('update')

    mountList({ 'onUpdate:content': onUpdate }, { 'page:save': true }).then(({ wrapper }) => {
      const list = wrapper.findComponent(VirtualList)

      const rows = list.props('modelValue')

      expect(list.props('lockAxis')).to.equal('x')
      list.vm.$emit('drop', { changed: true, item: rows[1], oldIndex: 1, newIndex: 0, list: [rows[1], rows[0]] })
    })

    cy.get('@update').should((spy) => {
      expect(spy.lastCall.args[0].map((item) => item.id)).to.deep.equal(['c2', 'c1'])
    })
  })

  it('displays element type in panel title', () => {
    mountList()
    cy.get('.element-type').first().should('contain', 'heading')
  })

  it('displays element title in panel', () => {
    mountList()
    cy.get('.element-title').first().should('contain', 'Hello')
  })

  it('renders search field', () => {
    mountList()
    cy.get('.v-text-field').should('exist')
  })

  it('filters after typing pauses and clears immediately', () => {
    mountList()
    cy.clock(Date.now(), ['setTimeout', 'clearTimeout'])

    cy.get('.search input').type('World')
    cy.contains('.element-title', 'Hello').should('be.visible')
    cy.tick(300)
    cy.contains('.element-title', 'Hello').should('not.exist')

    cy.get('.search input').type('x')
    cy.get('.search .v-field__clearable').click()
    cy.contains('.element-title', 'Hello').should('be.visible')
    cy.tick(300)
    cy.contains('.element-title', 'Hello').should('be.visible')
  })

  it('shows bulk actions menu with page:save permission', () => {
    mountList({}, { 'page:save': true })
    cy.get('.bulk').should('exist')
    cy.contains('Actions').should('exist')
  })

  it('makes copied reactive content available in the action menus', () => {
    const items = reactive(content.map((item) => ({ ...item, data: { ...item.data } })))

    mountList({ content: items }, { 'page:save': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageDetailContentList).vm

      vm.copy(0)
      expect(vm.clipboard.get('page-content')).to.deep.equal([
        { ...content[0], id: null },
      ])
    })

    cy.get('.bulk > .v-btn').should('not.be.disabled')
    cy.get('.v-expansion-panel-title .btn-actions button').eq(1).click()
    cy.contains('.v-overlay .v-btn', 'Paste before').should('exist')
    cy.contains('.v-overlay .v-btn', 'Paste after').should('exist')
  })

  it('copies all selected elements from the context menu of a selected element', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ vm }) => {
      select(vm, 0, 2)
      vm.copy(2)
      expect(vm.clipboard.get('page-content').map((el) => el.data.title)).to.deep.equal([
        'Item 0',
        'Item 2',
      ])

      vm.copy(1)
      expect(vm.clipboard.get('page-content').map((el) => el.data.title)).to.deep.equal(['Item 1'])
    })

    cy.get('.v-expansion-panel-title .btn-actions button').eq(0).click()
    cy.contains('.v-overlay .v-btn', 'Copy (2)').should('exist')
    cy.contains('.v-overlay .v-btn', 'Cut (2)').should('exist')
  })

  it('merges the selected elements from the bulk menu', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ vm }) => select(vm, 0, 2))

    cy.get('.bulk .v-btn').first().click()
    cy.contains('.v-overlay .v-btn', 'Merge').click()

    cy.get('.v-expansion-panel').should('have.length', 2)
  })

  it('shows merge in the context menu of a selected element only', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ vm }) => select(vm, 0, 2))

    cy.get('.v-expansion-panel-title .btn-actions button').eq(0).click()
    cy.contains('.v-overlay .v-btn', 'Merge').should('exist')
    cy.get('body').type('{esc}')

    cy.get('.v-expansion-panel-title .btn-actions button').eq(1).click()
    cy.contains('.v-overlay--active .v-btn', 'Copy').should('exist')
    cy.contains('.v-overlay--active .v-btn', 'Merge').should('not.exist')
  })

  it('selects all shown elements if some are unselected and clears them if all are selected', () => {
    mountList({ content: contentItems(5) }, { 'page:save': true }).then(({ vm }) => {
      select(vm, 0, 2)
      expect(vm.allSelected).to.equal(false)

      vm.toggle()
      expect(vm.checkedCount).to.equal(5)
      expect(vm.allSelected).to.equal(true)

      vm.toggle()
      expect(vm.checkedCount).to.equal(0)
    })
  })

  it('hides merge with less than two selected elements', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ vm }) => select(vm, 0))

    cy.get('.bulk .v-btn').first().click()
    cy.contains('.v-overlay .v-btn', 'Copy (1)').should('exist')
    cy.contains('.v-overlay .v-btn', 'Merge').should('not.exist')
  })

  it('cuts only the current element from the context menu of an unselected element', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ owner, vm }) => {
      select(vm, 0, 2)
      vm.cut(1)
      expect(vm.clipboard.get('page-content').map((el) => el.data.title)).to.deep.equal(['Item 1'])
      expect(owner.content.map((el) => el.data.title)).to.deep.equal(['Item 0', 'Item 2'])
      expect(vm.checkedCount).to.equal(2)
    })
  })

  it('copies cut elements to the clipboard without their IDs', () => {
    mountList({}, { 'page:save': true }).then(({ owner, vm }) => {
      vm.cut(0)
      expect(vm.clipboard.get('page-content')).to.deep.equal([{ ...content[0], data: { ...content[0].data }, id: null }])
      expect(owner.content.map((el) => el.id)).to.deep.equal(['c2'])
    })
  })

  it('marks an element as changed after changing its type', () => {
    mountList({}, { 'page:save': true }).then(({ owner, vm }) => {
      const done = vm.change(0)
      close({ type: 'text' })

      return done.then(() => {
        expect(owner.content[0]).to.include({ id: 'c1', type: 'text', _changed: true })
      })
    })
  })

  it('reports a changed element removed while the schema dialog was open', () => {
    mountList({}, { 'page:save': true }).then(({ owner, vm }) => {
      const add = cy.spy(vm.messages, 'add')
      const done = vm.change(0)

      owner.content = owner.content.slice(1)
      close({ type: 'text' })

      return done.then(() => {
        expect(add).to.have.been.calledWith('Content element not found', 'error')
        expect(owner.content).to.deep.equal([content[1]])
      })
    })
  })

  it('changes the type chosen in the schema dialog of the element where it is now', () => {
    mountList({}, { 'page:save': true }).then(({ owner, vm }) => {
      const done = vm.change(0)

      expect(modal.props).to.deep.equal({ elements: false, lang: vm.item.lang })
      owner.content.unshift({ id: 'c0', type: 'text', group: 'main', data: {} })
      close({ type: 'text' })

      return done.then(() => {
        expect(owner.content[1]).to.include({ id: 'c1', type: 'text', _changed: true })
      })
    })
  })

  it('replaces the split element where it is after the content changed meanwhile', () => {
    const list = [{ id: 'c1', type: 'text', group: 'main', data: { text: '# Title\n\nParagraph' } }]

    mountList({ content: list }, { 'page:save': true }).then(({ owner, vm }) => {
      const done = vm.split(0)
      owner.content = [{ id: 'c0', type: 'heading', group: 'main', data: { title: 'First' } }, ...owner.content]

      return done.then(() => {
        expect(owner.content.map((el) => el.type)).to.deep.equal(['heading', 'heading', 'text'])
        expect(owner.content[0].id).to.equal('c0')
        expect(owner.content[1].data.title).to.equal('Title')
        expect(owner.content[2].data.text).to.equal('Paragraph')
      })
    })
  })

  it('shows no count in the context menu of an unselected element', () => {
    mountList({ content: contentItems(3) }, { 'page:save': true }).then(({ vm }) => select(vm, 0, 2))
    cy.get('.v-expansion-panel-title .btn-actions button').eq(1).click()
    cy.get('.v-overlay .v-btn').contains(/^\s*Copy\s*$/).should('exist')
    cy.get('.v-overlay .v-btn').contains(/^\s*Cut\s*$/).should('exist')
  })

  it('hides bulk actions without page:save permission', () => {
    mountList()
    cy.get('.bulk').should('not.exist')
  })

  it('offers only copying in the context menu without page:save permission', () => {
    mountList({}, { 'element:add': true }).then(({ vm }) => {
      expect(vm.actions.map((action) => action.key)).to.deep.equal(['copy'])
    })
    cy.get('.v-expansion-panel-title .btn-actions button').eq(1).click()
    cy.get('.v-overlay .v-btn').contains(/^\s*Copy\s*$/).should('exist')
    cy.get('.v-overlay .action-cut').should('not.exist')
    cy.get('.v-overlay .action-share').should('not.exist')
    cy.get('.v-overlay .action-split').should('not.exist')
  })

  it('shows add element button with page:save permission', () => {
    mountList({}, { 'page:save': true })
    cy.get('button.btn-add').should('exist')
  })

  it('hides add element button without page:save permission', () => {
    mountList()
    cy.get('button.btn-add').should('not.exist')
  })

  it('shows AI refine textarea with page:refine and page:save permission', () => {
    mountList({}, { 'page:refine': true, 'page:save': true })
    cy.get('textarea').should('exist')
  })

  it('hides AI refine textarea without page:save permission', () => {
    mountList({}, { 'page:refine': true })
    cy.get('.prompt').should('not.exist')
  })

  it('refines the content and shows the success state for a while', () => {
    const refined = JSON.stringify([{ id: 'c1', type: 'heading', data: { title: 'Better' } }])
    const mutate = cy.stub().resolves({ data: { refine: refined } })

    cy.clock(Date.now(), ['setTimeout', 'clearTimeout'])
    mountList({}, { 'page:refine': true, 'page:save': true }, { mutate }).then(({ vm, owner }) => {
      vm.chat = 'Improve'

      return vm.refine().then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(owner.content[0].data.title).to.equal('Better')
        expect(owner.content[0]._changed).to.equal(true)
        expect(vm.refining).to.equal(false)
        expect(vm.refined).to.equal(true)
        expect(vm.chat).to.equal('')
      }).then(() => vm)
    }).then((vm) => {
      cy.tick(3000).then(() => expect(vm.refined).to.equal(false))
    })
  })

  it('ignores refine requests while refining or without prompt', () => {
    const mutate = cy.stub().returns(new Promise(() => {}))

    mountList({}, { 'page:refine': true, 'page:save': true }, { mutate }).then(({ vm }) => {
      vm.refine()
      expect(mutate).not.to.have.been.called

      vm.chat = 'Improve'
      vm.refine()
      vm.refine()
      expect(mutate).to.have.been.calledOnce
      expect(vm.refining).to.equal(true)
    })
  })

  it('hides AI refine textarea without page:refine permission', () => {
    mountList()
    cy.get('.prompt').should('not.exist')
  })

  it('shows checkbox in panel title with page:save permission', () => {
    mountList({}, { 'page:save': true })
    cy.get('.v-expansion-panel-title .v-checkbox-btn').should('exist')
  })

  it('clears the error state when deleting an invalid content element', () => {
    let vm

    mountList({}, { 'page:save': true }).then((mounted) => {
      vm = mounted.vm
      vm.panel = [vm.content[0].id]
      vm.edit.patch(vm.content[0], { _error: true })
      expect(vm.content[0]._error).to.equal(true)
      vm.remove(0)
    })

    // the error state is derived from the remaining entries
    cy.wrap(null).should(() => {
      expect(vm.content.map((el) => el.id)).to.deep.equal(['c2'])
      expect(vm.content.some((el) => el._error)).to.equal(false)
    })

    cy.then(() => {
      vm.edit.patch(vm.content[0], { _error: true })

      expect(vm.content[0]._error).to.equal(true)
      expect(vm.panel).to.deep.equal([])
    })
  })

  it('adds files from a selected shared element to the page assets', () => {
    mountList({ content: [] }).then(({ owner, vm }) => {
      const file = { disk: 'private', id: 'file-1', path: 'draft.jpg', previews: {} }

      vm.add({ id: 'element-1', name: 'Shared', files: [file] }, null)

      expect(owner.assets['file-1']).to.deep.equal(file)
      expect(owner.elements['element-1'].files).to.deep.equal([file])
      expect(owner.content[0].refid).to.equal('element-1')
    })
  })

  it('inserts elements at the position by the edit context of the page', () => {
    const onChange = cy.spy()

    mountList({ onChange }, { 'page:save': true }).then(({ owner, vm }) => {
      vm.add({ type: 'text' }, 1)
      vm.add({ type: 'heading' }, 0)

      expect(owner.content.map((el) => el.type)).to.deep.equal(['heading', 'heading', 'text', 'text'])
      expect(owner.content.map((el) => el.id).filter((id) => id.startsWith('c'))).to.deep.equal(['c1', 'c2'])
      expect(owner.content[0].group).to.equal('main')
      expect(onChange).to.have.been.calledWith('content')
    })

    // the new entries are marked as changed like the edited ones
    cy.get('.v-expansion-panel.content.changed').should('have.length', 2)
  })

  it('inserts the element chosen in the schema dialog', () => {
    mountList({}, { 'page:save': true }).then(({ owner, vm }) => {
      const count = owner.content.length

      vm.insert(0)
      expect(modal.props).to.deep.equal({ lang: vm.item.lang })
      close({ type: 'text' })

      cy.wrap(owner).should(() => {
        expect(owner.content).to.have.length(count + 1)
        expect(owner.content[0].type).to.equal('text')
      })
    })
  })

  it('neither opens the schema dialog nor removes elements without page:save', () => {
    mountList().then(({ owner, vm }) => {
      const add = cy.spy(vm.messages, 'add')

      vm.insert()
      vm.remove(0)

      expect(modal.show).to.equal(false)
      expect(owner.content).to.have.length(content.length)
      expect(add).to.have.been.calledTwice
    })
  })

  it('labels the selection checkbox of each element by its title', () => {
    mountList({}, { 'page:save': true })
    cy.get('.v-expansion-panel-title .v-checkbox-btn input').first().should('have.attr', 'aria-label', 'Select Hello')
  })

  it('inserts nothing if the schema dialog is closed', () => {
    mountList({}, { 'page:save': true }).then(({ owner, vm }) => {
      const count = owner.content.length

      vm.insert()
      close()

      return new Promise((res) => setTimeout(res, 0)).then(() => {
        expect(owner.content).to.have.length(count)
        expect(modal.show).to.equal(false)
      })
    })
  })

  it('names shared elements which are not available and does not offer to unshare them', () => {
    const refs = [
      { id: 'c1', type: 'reference', refid: 'e1', group: 'main' },
      { id: 'c2', type: 'reference', refid: 'e2', group: 'main' },
    ]

    mountList({ content: refs, elements: { e1: { id: 'e1', name: 'Footer', type: 'text', data: {}, files: [] } } }, { 'page:save': true }).then(({ vm }) => {
      const unshare = vm.actions.find((action) => action.key === 'unshare')

      expect(unshare.applies(refs[0])).to.equal(true)
      expect(unshare.applies(refs[1])).to.equal(false)
    })
    cy.get('.element-title').eq(0).should('contain', 'Footer')
    cy.get('.element-title').eq(1).should('contain', 'Shared element')
    cy.get('[aria-label="Select Shared element"]').should('exist')
  })

  it('keeps normalized files when making content shared', () => {
    let owner
    const mutate = cy.stub().resolves({
      data: {
        addElement: {
          id: 'element-1',
          data: '{}',
          files: [{
            disk: 'private',
            id: 'file-1',
            path: 'published.jpg',
            previews: '{}',
            latest: {
              data: '{"path":"draft.jpg","previews":{"500":"draft-500.webp"}}',
              aux: '{}',
            },
          }],
        },
      },
    })
    const item = { id: 'c1', type: 'heading', group: 'main', data: {} }

    mountList({ content: [item] }, { 'element:add': true, 'page:save': true }, { mutate }).then((mounted) => {
      owner = mounted.owner
      mounted.vm.share(0)
    })

    cy.wrap(null).should(() => {
      const value = owner.elements

      expect(value['element-1'].files[0].path).to.equal('draft.jpg')
      expect(value['element-1'].files[0].previews).to.deep.equal({ 500: 'draft-500.webp' })
      expect(owner.assets['file-1']).to.deep.equal(value['element-1'].files[0])
      expect(owner.content[0]).to.deep.include({ id: 'c1', type: 'reference', refid: 'element-1' })
    })
  })

  it('creates only one shared element if sharing is requested twice', () => {
    let resolve
    const mutate = cy.stub().returns(new Promise((r) => { resolve = r }))
    const item = { id: 'c1', type: 'heading', group: 'main', data: {} }

    mountList({ content: [item] }, { 'element:add': true, 'page:save': true }, { mutate }).then((mounted) => {
      const pending = mounted.vm.share(0)

      expect(mounted.vm.share(0)).to.be.undefined
      expect(mutate).to.have.been.calledOnce

      resolve({ data: { addElement: { id: 'element-1', data: '{}', files: [] } } })

      return pending.then(() => {
        expect(mounted.vm.sharing.size).to.equal(0)
      })
    })
  })

  it('moves the focused element with Alt+ArrowUp/ArrowDown', () => {
    const onUpdate = cy.spy().as('update')
    const alt = (key) => new KeyboardEvent('keydown', { key, altKey: true, bubbles: true, cancelable: true })
    const order = (keys) => cy.get('.v-expansion-panel.content').should(($els) => {
      expect([...$els].map((el) => el.dataset.key)).to.deep.equal(keys)
    })

    mountList({ 'onUpdate:content': onUpdate, content: reactive(contentItems(3)) }, { 'page:save': true })

    cy.get('[data-key="c0"] .item-handle').focus().then(($btn) => {
      $btn[0].dispatchEvent(alt('ArrowDown'))
    })
    order(['c1', 'c0', 'c2'])
    cy.focused().closest('.content').should('have.attr', 'data-key', 'c0')
    cy.get('@update').should('have.been.calledOnce')

    cy.focused().then(($btn) => {
      $btn[0].dispatchEvent(alt('ArrowUp'))
    })
    order(['c0', 'c1', 'c2'])
    cy.focused().then(($btn) => {
      $btn[0].dispatchEvent(alt('ArrowUp')) // already the first element
    })
    cy.get('@update').should('have.been.calledTwice')
  })

  it('skips hidden elements when moving with Alt+Arrow', () => {
    let owner

    mountList({ content: contentItems(3) }, { 'page:save': true }).then((mounted) => {
      owner = mounted.owner
      mounted.vm.$.proxy.hidden = new Set([mounted.vm.content[1]])
    })

    cy.get('[data-key="c0"] .item-handle').focus().then(($btn) => {
      $btn[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true, cancelable: true }))
    })
    // hidden elements aren't rendered
    cy.get('.v-expansion-panel.content').should(($els) => {
      expect([...$els].map((el) => el.dataset.key)).to.deep.equal(['c2', 'c0'])
    })
    cy.wrap(null).should(() => {
      expect(owner.content.map((el) => el.id)).to.deep.equal(['c1', 'c2', 'c0'])
    })
  })

  it('does not move elements with Alt+Arrow without page:save permission', () => {
    mountList({ content: contentItems(2) })

    cy.get('[data-key="c0"] .item-handle').then(($btn) => {
      const e = new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true, cancelable: true })
      $btn[0].dispatchEvent(e)
      expect(e.defaultPrevented).to.equal(false)
    })
    cy.get('.v-expansion-panel.content').first().should('have.attr', 'data-key', 'c0')
  })
})
