import ElementListItems from '../../../js/components/ElementListItems.vue'
import { useUserStore } from '../../../js/stores'
import { applicable, listCore } from '../../../js/lists'
import { close, modal } from '../../../js/modal'
import SchemaDialog from '../../../js/components/SchemaDialog.vue'
import EditBulkDialog from '../../../js/components/EditBulkDialog.vue'
import { trigger } from '../../../js/shortcuts'

const stubs = {
  SchemaItems: { template: '<div class="schema-items-stub" />' },
}

// "early" sets the permissions before mounting, e.g. for shortcuts registered on mount
function mountList(props = {}, perms = {}, apollo = {}, early = false) {
  return cy.mount(ElementListItems, {
    props: {
      ...props,
    },
    global: {
      stubs,
      plugins: early ? [{ install: () => (useUserStore().me = { permission: perms }) }] : [],
      mocks: {
        $apollo: {
          query: () => Promise.resolve({
            data: { elements: { data: [], paginatorInfo: { lastPage: 1 } } },
          }),
          mutate: () => Promise.resolve({ data: {} }),
          cache: { diff: () => ({ complete: true }), evict() {}, gc() {} },
          clearStore: () => Promise.resolve(),
          ...apollo,
        },
      },
    },
  }).then(({ wrapper }) => {
    const user = useUserStore()
    user.me = { permission: perms }

    return { wrapper }
  })
}

describe('ElementListItems', () => {
  beforeEach(() => {
    document.querySelector('[data-cy-root]').id = 'app'
  })

  afterEach(() => {
    document.querySelector('#app')?.removeAttribute('data-reverb')
  })

  it('renders the component', () => {
    mountList({}, { 'element:view': true })
    cy.get('.header').should('exist')
  })

  it('only fetches the files if the user may see them', () => {
    for (const files of [true, false]) {
      const query = Cypress.sinon.stub().resolves({ data: { elements: { data: [], paginatorInfo: { lastPage: 1 } } } })

      mountList({}, { 'element:view': true, 'file:view': files }, { query }, true)
      cy.wrap(null).should(() => {
        expect(query.called).to.equal(true)
        expect(query.lastCall.args[0].variables.files).to.equal(files)
        expect(query.lastCall.args[0].variables.filter).not.to.have.property('files')
      })
    }
  })

  it('renders search field', () => {
    mountList({}, { 'element:view': true })
    cy.get('.v-text-field').should('exist')
  })

  it('renders sort menu button', () => {
    mountList({}, { 'element:view': true })
    cy.get('.btn-sort button').should('exist')
  })

  it('shows the translated active sort option', () => {
    mountList({}, { 'element:view': true })
    cy.get('.btn-sort button').click()
    cy.contains('.v-overlay .v-list .v-btn', 'Name').scrollIntoView().click()
    cy.get('.btn-sort button').should('contain', 'Name').and('not.contain', 'NAME')
  })

  it('shows title-case sort options', () => {
    mountList({}, { 'element:view': true })
    cy.get('.btn-sort button').click()
    cy.get('.v-overlay .v-list .v-btn').then(($buttons) => {
      expect([...$buttons].map((button) => button.textContent.trim())).to.deep.equal([
        'Latest', 'Oldest', 'Latest edit', 'Oldest edit', 'Name', 'Type', 'Editor'
      ])
    })
  })

  it('sorts by latest and oldest edit', () => {
    const query = cy.stub().resolves({
      data: { elements: { data: [], paginatorInfo: { lastPage: 1 } } }
    })

    mountList({}, { 'element:view': true }, { query })

    cy.get('.btn-sort button').click()
    cy.contains('.v-overlay .v-list .v-btn', 'Latest edit').scrollIntoView().click()
    cy.get('.btn-sort button').should('contain', 'Latest edit')
    cy.then(() => {
      expect(query.lastCall.args[0].variables.sort).to.deep.equal([
        { column: 'LATEST_ID', order: 'DESC' }
      ])
    })

    cy.get('.btn-sort button').click()
    cy.contains('.v-overlay .v-list .v-btn', 'Oldest edit').scrollIntoView().click()
    cy.get('.btn-sort button').should('contain', 'Oldest edit')
    cy.then(() => {
      expect(query.lastCall.args[0].variables.sort).to.deep.equal([
        { column: 'LATEST_ID', order: 'ASC' }
      ])
    })
  })

  it('renders checkbox for bulk selection', () => {
    mountList({}, { 'element:view': true })
    cy.get('.v-checkbox-btn').should('exist')
  })

  it('shows add button with element:add permission and not embed', () => {
    mountList({ embed: false }, { 'element:view': true, 'element:add': true })
    cy.get('button.btn-add').should('exist')
  })

  it('focuses the search field and opens the element type picker via shortcuts', () => {
    mountList({ embed: false }, { 'element:view': true, 'element:add': true }, {}, true)
    cy.get('.search input').should('exist')
    cy.then(() => expect(trigger('search')).to.equal(true))
    cy.get('.search input').should('have.focus')
    cy.then(() => {
      expect(modal.show).to.equal(false)
      trigger('create')
      expect(modal.component).to.equal(SchemaDialog)
      expect(modal.props).to.deep.equal({ elements: false })
      expect(modal.show).to.equal(true)
      close(false)
    })
  })

  it('adds an element of the chosen type', () => {
    const mutate = cy.stub().resolves({ data: { addElement: { id: 'element-1', type: 'text', data: '{}' } } })

    mountList({ embed: false }, { 'element:view': true, 'element:add': true }, { mutate }).then(({ wrapper }) => {
      cy.get('button.btn-add').first().click()
      cy.then(() => close({ type: 'text' }))
      cy.wrap(mutate).should('have.been.calledOnce').then(() => {
        expect(mutate.firstCall.args[0].variables.input.type).to.equal('text')
      })
      cy.wrap(wrapper).should(() => {
        // the mount root is the Cypress wrapper, not the list
        const list = wrapper.findComponent(ElementListItems)
        const item = list.vm.items[0]
        expect(item).to.include({ id: 'element-1', type: 'text', published: true })
        expect(item.data).to.deep.equal({})
        expect(list.emitted('select')[0][0]).to.include({ id: 'element-1', published: true })
      })
    })
  })

  it('adds nothing if the type picker is dismissed', () => {
    const mutate = cy.stub().resolves({ data: {} })

    mountList({ embed: false }, { 'element:view': true, 'element:add': true }, { mutate }).then(() => {
      cy.get('button.btn-add').first().click()
      cy.then(() => close(false))
      cy.then(() => expect(mutate).not.to.have.been.called)
    })
  })

  it('registers no shortcuts when embedded', () => {
    mountList({ embed: true }, { 'element:view': true })
    cy.get('.search input').should('exist')
    cy.then(() => expect(trigger('search')).to.equal(false))
  })

  it('hides add button when embed is true', () => {
    mountList({ embed: true }, { 'element:view': true, 'element:add': true })
    cy.get('button.btn-add').should('not.exist')
  })

  it('hides add button without element:add permission', () => {
    mountList({}, { 'element:view': true })
    cy.get('button.btn-add').should('not.exist')
  })

  it('renders reload button', () => {
    mountList({}, { 'element:view': true })
    cy.get('button.btn-reload').should('exist')
  })

  it('uses the Apollo cache for element queries', () => {
    document.querySelector('#app').dataset.reverb = '{}'
    const query = cy.stub().resolves({
      data: { elements: { data: [], paginatorInfo: { lastPage: 1 } } },
    })

    mountList({ embed: true }, { 'element:view': true }, { query }).then(({ wrapper }) => {
      return wrapper.findComponent(ElementListItems).vm.search().then(() => {
        expect(query.lastCall.args[0].fetchPolicy).to.equal('cache-first')
      })
    })
  })

  it('requeries an evicted element list when reactivated', () => {
    document.querySelector('#app').dataset.reverb = '{}'
    const query = cy.stub().resolves({
      data: { elements: { data: [], paginatorInfo: { lastPage: 1 } } },
    })
    const diff = cy.stub().returns({ complete: false })

    mountList({ embed: true }, { 'element:view': true }, {
      query,
      cache: { diff, evict() {}, gc() {} },
      clearStore: () => Promise.resolve(),
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ElementListItems).vm
      const calls = query.callCount
      vm.loading = false

      return listCore.activated.call(vm).then(() => {
        expect(diff).to.have.been.calledOnce
        expect(query.callCount).to.equal(calls + 1)
      })
    })
  })

  it('drops the cached list before a manual reload', () => {
    const calls = []
    const query = cy.stub().callsFake(() => {
      calls.push('query')
      return Promise.resolve({
        data: { elements: { data: [], paginatorInfo: { lastPage: 1 } } },
      })
    })
    const clearStore = cy.stub().callsFake(() => {
      calls.push('clearStore')
      return Promise.resolve()
    })

    mountList({}, { 'element:view': true }, {
      query,
      cache: { diff: () => ({ complete: true }), evict: (opts) => calls.push('evict:' + opts.fieldName), gc() {} },
      clearStore,
    }).then(({ wrapper }) => {
      return wrapper.findComponent(ElementListItems).vm.reload().then(() => {
        expect(calls).to.deep.equal(['evict:elements', 'query'])
      })
    })
  })

  it('shows loading state initially', () => {
    // the initial search requires the view permission and must not finish
    mountList({}, { 'element:view': true }, { query: () => new Promise(() => {}) }, true)
    cy.contains('Loading').should('exist')
  })

  it('loads latest files used by shared elements', () => {
    const query = cy.stub().resolves({
      data: {
        elements: {
          data: [{
            id: 'element-1',
            data: '{}',
            latest: {
              data: '{"name":"Shared"}',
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
          }],
          paginatorInfo: { lastPage: 1 },
        },
      },
    })

    mountList({}, { 'element:view': true, 'file:view': true }, { query }).then(({ wrapper }) => {
      return wrapper.findComponent(ElementListItems).vm.search().then((items) => {
        expect(items[0].files[0].disk).to.equal('private')
        expect(items[0].files[0].path).to.equal('draft.jpg')
        expect(items[0].files[0].previews).to.deep.equal({ 500: 'draft-500.webp' })
      })
    })
  })

  it('edits one item without changing the bulk selection', () => {
    const mutate = cy.stub().resolves({ data: { bulkElement: { ids: ['element-1'] } } })

    mountList({}, { 'element:save': true, 'element:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ElementListItems).vm
      const item = { id: 'element-1' }
      vm.items = [item, { id: 'element-2' }]
      vm.checked = new Set(['element-2'])

      // the reloaded list still contains both items
      cy.stub(vm, 'search').resolves(vm.items)

      const editing = vm.runAction('edit', item)
      expect(modal.component).to.equal(EditBulkDialog)
      expect(modal.props).to.deep.equal({ count: 1, type: 'element' })
      close({ lang: 'de' })

      return editing.then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: ['element-1'],
          input: { lang: 'de' },
        })
        expect([...vm.checked]).to.deep.equal(['element-2'])
      })
    })
  })

  it('counts the selected items affected by the bulk actions', () => {
    const perms = Object.fromEntries(['publish', 'save', 'drop', 'keep', 'purge'].map((action) => ['element:' + action, true]))

    mountList({}, perms).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ElementListItems).vm
      vm.items = [
        { id: 'element-1', published: true },
        { id: 'element-2', published: false, deleted_at: '2026-01-01' },
        { id: 'element-3', published: false },
      ]

      const counts = () => Object.fromEntries(applicable(vm.actions, null, vm.selected()).map((action) => [action.key, action.count]))

      vm.checked = new Set(['element-1'])
      expect(counts()).to.deep.equal({ edit: 1, drop: 1, purge: 1 })

      // trashed drafts can't be published
      vm.checked = new Set(['element-1', 'element-2', 'element-3'])
      expect(counts()).to.deep.equal({ publish: 1, edit: 3, drop: 2, keep: 1, purge: 3 })
    })
  })

  describe('list keys', () => {
    const query = () => cy.stub().resolves({
      data: {
        elements: {
          data: ['element-1', 'element-2'].map((id) => ({
            id,
            type: 'text',
            data: '{}',
            latest: { data: '{"name":"' + id + '"}', files: [] },
          })),
          paginatorInfo: { lastPage: 1 },
        },
      },
    })

    const load = ({ wrapper }) => wrapper.findComponent(ElementListItems).vm.search()

    const press = (id, key) => cy.get(`.items [data-id="${id}"] .item-content`).then(($el) => {
      $el[0].focus()
      $el[0].dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }))
    })

    it('toggles the focused element with Space', () => {
      mountList({}, { 'element:view': true }, { query: query() }).then(load)

      press('element-2', ' ')
      cy.get('.items [data-id="element-2"] .item-check input').should('be.checked').and('have.attr', 'aria-label', 'Select element-2')
      cy.get('.items [data-id="element-1"] .item-check input').should('not.be.checked')
      press('element-2', ' ')
      cy.get('.items [data-id="element-2"] .item-check input').should('not.be.checked')
    })

    it('leaves Space on the checkbox to the browser', () => {
      mountList({}, { 'element:view': true }, { query: query() }).then(load)

      cy.get('.items [data-id="element-2"] .item-check input').then(($el) => {
        const ev = new KeyboardEvent('keydown', { key: ' ', bubbles: true, cancelable: true })
        $el[0].dispatchEvent(ev)
        expect(ev.defaultPrevented).to.equal(false)
      })
      cy.get('.items [data-id="element-2"] .item-check input').should('not.be.checked')
    })

    it('does not delete with Backspace outside of macOS', () => {
      const mutate = cy.stub().resolves({ data: { dropElement: [] } })
      mountList({}, { 'element:view': true, 'element:drop': true }, { query: query(), mutate }).then(load)

      press('element-1', 'Backspace')
      cy.wait(100)
      cy.then(() => expect(mutate).not.to.have.been.called)
    })

    it('deletes the focused element with Del', () => {
      const mutate = cy.stub().resolves({ data: { dropElement: [] } })
      mountList({}, { 'element:view': true, 'element:drop': true }, { query: query(), mutate }).then(load)

      press('element-1', 'Delete')
      cy.wrap(mutate).should('have.been.calledOnce').then(() => {
        expect(mutate.firstCall.args[0].variables.id).to.deep.equal(['element-1'])
      })
    })

    it('does not delete from an embedded list', () => {
      const mutate = cy.stub().resolves({ data: { dropElement: [] } })
      mountList({ embed: true }, { 'element:view': true, 'element:drop': true }, { query: query(), mutate }).then(load)

      press('element-1', 'Delete')
      cy.get('.items [data-id="element-1"]').should('exist').then(() => {
        expect(mutate).not.to.have.been.called
      })
    })
  })
})
