import ListActions from '../../../js/components/ListActions.vue'
import { applicable, listCore } from '../../../js/lists'
import PageLangSelect from '../../../js/components/PageLangSelect.vue'
import PageListItems from '../../../js/components/PageListItems.vue'
import PageBulkDialog from '../../../js/components/PageBulkDialog.vue'
import TranslateDialog from '../../../js/components/TranslateDialog.vue'
import { close, modal } from '../../../js/modal'
import { AI_EDITOR } from '../../../js/pages'
import { apolloClient } from '../../../js/graphql'
import { CHANGED, emit } from '../../../js/echo'
import { isMac } from '../../../js/commands'
import { useLanguageStore, useTranslationStore, useUserStore } from '../../../js/stores'
import { toRaw } from 'vue'

// number of selected pages each bulk action applies to, 0 if not offered
function count(vm, key) {
  return applicable(vm.actions, null, vm.selected().map((stat) => stat.data)).find((action) => action.key === key)?.count || 0
}

// keys of the actions offered for the page in the item menu
function keys(vm, page, group = null) {
  return applicable(vm.actions, page).filter((action) => !group || action.group === group).map((action) => action.key)
}

const stubs = {
  Draggable: {
    template: '<div class="draggable-stub" />',
    props: ['modelValue'],
    data() { return { statsFlat: [] } },
    methods: { getSiblings() { return [] }, add() {}, remove() {}, move() {}, addMulti() {} },
  },
}

function mountList(props = {}, perms = {}, apollo = {}, lang = null) {
  // the translation helpers and store use the default client
  for (const name of ['query', 'mutate']) {
    if (apollo[name]) {
      const stub = apolloClient[name].restore ? apolloClient[name] : cy.stub(apolloClient, name)
      stub.callsFake((...args) => apollo[name](...args))
    }
  }

  return cy.mount(PageListItems, {
    props: {
      ...props,
    },
    global: {
      stubs,
      mocks: {
        $apollo: {
          query: () => Promise.resolve({
            data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
          }),
          mutate: () => Promise.resolve({ data: {} }),
          cache: { evict() {}, gc() {} },
          ...apollo,
        },
      },
      plugins: [{
        install() {
          const user = useUserStore()
          user.me = { permission: perms }

          if (lang) {
            useLanguageStore().available = ['en', 'de', 'fr']
            user.me.settings = { page: { lang } }
          }
        }
      }],
    },
  })
}

describe('PageListItems', () => {
  beforeEach(() => {
    document.querySelector('[data-cy-root]').id = 'app'
    cy.on('uncaught:exception', () => false)
  })

  afterEach(() => {
    document.querySelector('#app')?.removeAttribute('data-reverb')
    // stops polling the translation batches of the test
    useTranslationStore().clear()
  })

  it('renders the component', () => {
    mountList({}, { 'page:view': true })
    cy.get('.header').should('exist')
  })

  it('uses the surface color for the drag placeholder', () => {
    mountList({}, { 'page:view': true })
    cy.get('.draggable-stub').then(($tree) => {
      const wrapper = document.createElement('div')
      const inner = document.createElement('div')

      wrapper.className = 'drag-placeholder-wrapper'
      wrapper.style.setProperty('--v-theme-background', '30, 41, 59')
      wrapper.style.setProperty('--v-theme-surface', '255, 255, 255')
      inner.className = 'tree-node-inner'
      wrapper.append(inner)
      $tree[0].append(wrapper)
    })
    cy.get('.drag-placeholder-wrapper .tree-node-inner')
      .should('have.css', 'background-color', 'rgb(255, 255, 255)')
  })

  it('renders search field', () => {
    mountList({}, { 'page:view': true })
    cy.get('.v-text-field').should('exist')
  })

  it('renders checkbox for bulk selection', () => {
    mountList({}, { 'page:view': true })
    cy.get('.v-checkbox-btn').should('exist')
  })

  it('renders reload button', () => {
    mountList({}, { 'page:view': true })
    cy.get('button.btn-reload').should('exist')
  })

  it('shows add button with page:add permission and not embed', () => {
    mountList({ embed: false }, { 'page:view': true, 'page:add': true })
    cy.get('button.btn-add').should('exist')
  })

  it('hides add button when embed is true', () => {
    mountList({ embed: true }, { 'page:view': true, 'page:add': true })
    cy.get('button.btn-add').should('not.exist')
  })

  it('hides add button without page:add permission', () => {
    mountList({}, { 'page:view': true })
    cy.get('button.btn-add').should('not.exist')
  })

  it('returns an empty page list without the view permission', () => {
    mountList({}, {}).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      return vm.pages({}, 1, 10).then((result) => {
        expect(result).to.deep.equal({ data: [], currentPage: 1, lastPage: 1 })
      })
    })
  })

  it('shows no entries message when not loading and items are empty', () => {
    mountList({}, { 'page:view': true })
    cy.contains('No entries found').should('exist')
  })

  it('hides sort dropdown in tree view (default)', () => {
    mountList({ filter: { view: 'tree' } }, { 'page:view': true })
    cy.get('.btn-sort button').should('not.exist')
  })

  it('shows sort dropdown in list view', () => {
    mountList({ filter: { view: 'list' } }, { 'page:view': true })
    cy.get('.btn-sort button').should('exist')
  })

  it('shows title-case sort options in list view', () => {
    mountList({ filter: { view: 'list' } }, { 'page:view': true })
    cy.get('.btn-sort button').click()
    cy.get('.v-overlay .v-list .v-btn').then(($buttons) => {
      expect([...$buttons].map((button) => button.textContent.trim())).to.deep.equal([
        'Tree', 'Latest', 'Oldest', 'Latest edit', 'Oldest edit', 'Name', 'Editor'
      ])
    })
  })

  it('sorts the list by latest and oldest edit', () => {
    const query = cy.stub().resolves({
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })

    mountList({ filter: { view: 'list' } }, { 'page:view': true }, { query })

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

  it('loads the saved list view with its active filters', () => {
    document.querySelector('#app').dataset.reverb = '{}'
    const query = cy.stub().resolves({
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })

    mountList({ embed: true, filter: { view: 'list', status: 0 } }, { 'page:view': true }, { query }).then(() => {
      expect(query).to.have.been.calledOnce
      expect(query.firstCall.args[0].fetchPolicy).to.equal('cache-first')
      expect(query.firstCall.args[0].variables.filter).to.deep.equal({ status: 0 })
      expect(query.firstCall.args[0].variables.sort).to.deep.equal([{ column: 'LFT', order: 'ASC' }])
    })
  })

  it('uses the Apollo cache for page tree queries', () => {
    document.querySelector('#app').dataset.reverb = '{}'
    const query = cy.stub().resolves({
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })

    mountList({ embed: true, filter: { view: 'tree' } }, { 'page:view': true }, { query }).then(() => {
      expect(query).to.have.been.calledOnce
      expect(query.firstCall.args[0].fetchPolicy).to.equal('cache-first')
    })
  })

  it('reconciles an invalidation received during the initial load', () => {
    const response = {
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    }
    let finishInitial
    const query = cy.stub()
    query.onFirstCall().returns(new Promise((resolve) => { finishInitial = resolve }))
    query.onSecondCall().resolves(response)
    const evict = cy.stub()
    const gc = cy.stub()

    mountList({ filter: { view: 'list' } }, { 'page:view': true }, {
      query,
      cache: { evict, gc },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      vm.outdated = true
      finishInitial(response)

      cy.wrap(null).should(() => {
        expect(query).to.have.been.calledTwice
        expect(evict).to.have.been.calledOnceWith({ id: 'ROOT_QUERY', fieldName: 'pages' })
        expect(gc).to.have.been.calledOnce
        expect(vm.outdated).to.equal(false)
      })
    })
  })

  it('keeps an invalidation received during the reconciliation visible', () => {
    const response = {
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    }
    let finishInitial
    let finishReconciliation
    const query = cy.stub()
    query.onFirstCall().returns(new Promise((resolve) => { finishInitial = resolve }))
    query.onSecondCall().returns(new Promise((resolve) => { finishReconciliation = resolve }))

    mountList({ filter: { view: 'list' } }, { 'page:view': true }, {
      query,
      cache: { evict() {}, gc() {} },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      vm.outdated = true
      finishInitial(response)

      cy.wrap(null).should(() => {
        expect(query).to.have.been.calledTwice
        expect(vm.outdated).to.equal(false)
      }).then(() => {
        vm.outdated = true
        finishReconciliation(response)
      }).then(() => {
        expect(query).to.have.been.calledTwice
        expect(vm.outdated).to.equal(true)
      })
    })
  })

  it('reloads from the network when reactivated without remote invalidation', () => {
    const query = cy.stub().resolves({
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })

    mountList({ embed: true, filter: { view: 'list' } }, { 'page:view': true }, { query }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      return listCore.activated.call(vm).then(() => {
        expect(query).to.have.been.calledTwice
        expect(query.lastCall.args[0].fetchPolicy).to.equal('network-only')
      })
    })
  })

  it('reloads when reactivated after a page was saved in this tab', () => {
    document.querySelector('#app').dataset.reverb = '{}'
    const query = cy.stub().resolves({
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })

    mountList({ embed: true, filter: { view: 'list' } }, { 'page:view': true }, { query }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      // lists kept up to date by the change events aren't loaded again
      expect(listCore.activated.call(vm)).to.be.undefined
      expect(query).to.have.been.calledOnce

      emit('page', CHANGED, { id: 'page-1' })
      expect(vm.edited).to.be.true
      expect(vm.outdated).to.be.false

      return listCore.activated.call(vm).then(() => {
        expect(query).to.have.been.calledTwice
        expect(query.lastCall.args[0].fetchPolicy).to.equal('cache-first')
        expect(vm.edited).to.be.false
      })
    })
  })

  it('keeps the patched tree rows of a page saved in this tab', () => {
    mountList({ defaults: { view: 'tree' }, filter: { view: 'tree' } }, { 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      // rows not loaded yet are fetched when their parent is opened
      emit('page', CHANGED, { id: 'page-1', lang: 'de' })
      expect(vm.edited).to.be.false

      vm.$refs.tree.statsFlat = [{ data: { id: 'page-1', lang: 'en', source: 'en' } }]

      emit('page', CHANGED, { id: 'page-1', lang: 'en' })
      expect(vm.edited).to.be.false

      // saving another variant changes the translation states of the shown one
      emit('page', CHANGED, { id: 'page-1', lang: 'de' })
      expect(vm.edited).to.be.true
    })
  })

  it('reloads the tree when a variant replaces the shown source variant', () => {
    mountList({ defaults: { view: 'tree' }, filter: { view: 'tree' } }, { 'page:view': true }, {}, 'de').then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      vm.$refs.tree.statsFlat = [{ data: { id: 'page-1', lang: 'en', source: 'en' } }]

      // the added German variant can't be patched into the row showing the English source
      emit('page', CHANGED, { id: 'page-1', lang: 'de' })
      expect(vm.edited).to.be.true
    })
  })

  it('reloads only the list view for search terms', () => {
    mountList({ filter: { view: 'tree' } }, { 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const reload = cy.stub(vm, 'debouncedReload')

      vm.term = 'home'
      return vm.$nextTick().then(() => {
        expect(reload).not.to.have.been.called
      })
    })
  })

  it('drops only the cached page lists before a manual reload', () => {
    const calls = []
    const query = cy.stub().callsFake(() => {
      calls.push('query')
      return Promise.resolve({
        data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
      })
    })
    const clearStore = cy.stub().resolves()

    mountList({ filter: { view: 'list' } }, { 'page:view': true }, {
      query,
      clearStore,
      cache: { evict: (opts) => calls.push('evict:' + opts.fieldName), gc() {} },
    })

    cy.get('button.btn-reload').click()
    cy.wrap(null).should(() => {
      expect(clearStore).not.to.have.been.called
      expect(query).to.have.been.calledTwice
      expect(calls).to.deep.equal(['query', 'evict:pages', 'query'])
    })
  })

  it('applies only the latest load of the pages', () => {
    let resolveFirst
    const page = (id) => ({ data: { pages: { data: [{ id, lang: 'en', source: 'en' }], paginatorInfo: { currentPage: 1, lastPage: 1 } } } })
    const query = cy.stub()
    query.onFirstCall().resolves(page('init'))
    query.onSecondCall().returns(new Promise((resolve) => (resolveFirst = resolve)))
    query.onThirdCall().resolves(page('new'))

    mountList({ filter: { view: 'list' } }, { 'page:view': true }, { query }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      cy.wrap(null).should(() => expect(vm.loading).to.equal(false))
      cy.then(() => {
        const first = cy.stub()
        vm.reload(false).then(first)
        const second = vm.reload(false)
        resolveFirst(page('old'))

        return second.then(() => {
          expect(first).not.to.have.been.called
          expect(vm.items.map((item) => item.id)).to.deep.equal(['new'])
          expect(vm.loading).to.equal(false)
        })
      })
    })
  })

  it('shows the refresh button while the pages are outdated', () => {
    mountList({}, { 'page:view': true }).then(({ wrapper }) => {
      wrapper.findComponent(PageListItems).vm.outdated = true
    })
    cy.get('button.btn-outdated').should('contain', 'Refresh')
  })

  it('removes every page list query', () => {
    const evict = cy.stub()
    const gc = cy.stub()

    mountList({}, { 'page:view': true }, { cache: { evict, gc } }).then(({ wrapper }) => {
      wrapper.findComponent(PageListItems).vm.invalidate()

      expect(evict).to.have.been.calledWith({ id: 'ROOT_QUERY', fieldName: 'pages' })
      expect(gc).to.have.been.calledOnce
    })
  })

  it('keeps the latest reload result when an older request finishes afterwards', () => {
    const response = (id, name) => ({
      data: {
        pages: {
          data: [{
            id,
            parent_id: null,
            created_at: '2026-01-01 00:00:00',
            deleted_at: null,
            editor: 'test@test.com',
            has: 0,
            restricted: false,
            latest: {
              id: `${id}-latest`,
              published: true,
              publish_at: null,
              data: JSON.stringify({ name }),
              editor: 'test@test.com',
              created_at: '2026-01-01 00:00:00'
            }
          }],
          paginatorInfo: { currentPage: 1, lastPage: 1 }
        }
      }
    })
    let finishInitial
    const query = cy.stub()
    query.onFirstCall().returns(new Promise((resolve) => { finishInitial = resolve }))
    query.onSecondCall().resolves(response('new', 'New page'))

    mountList({ filter: { view: 'list' } }, { 'page:view': true }, { query }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      return vm.reload(false).then(() => {
        finishInitial(response('old', 'Old page'))

        return Cypress.Promise.resolve().then(() => {
          expect(vm.items.map((item) => item.id)).to.deep.equal(['new'])
          expect(vm.loading).to.equal(false)
        })
      })
    })
  })

  it('refetches expanded branches with the active tree filters', () => {
    const response = (data) => ({
      data: {
        pages: {
          data,
          paginatorInfo: { currentPage: 1, lastPage: 1 }
        }
      }
    })
    const page = (id, parentId, name, has = 0) => ({
      id,
      parent_id: parentId,
      created_at: '2026-01-01 00:00:00',
      deleted_at: null,
      editor: 'test@test.com',
      has,
      restricted: false,
      latest: {
        id: `${id}-latest`,
        published: true,
        publish_at: null,
        data: JSON.stringify({ name }),
        editor: 'test@test.com',
        created_at: '2026-01-01 00:00:00'
      }
    })
    const query = cy.stub().callsFake(({ variables }) => {
      const data = variables.filter.parent_id === 'parent'
        ? [page('child', 'parent', 'Fresh child')]
        : [page('parent', null, 'Parent', 1)]

      return Promise.resolve(response(data))
    })

    mountList({ filter: { view: 'tree', status: 0 } }, { 'page:view': true }, { query }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const parent = { data: { id: 'parent' }, open: true }
      vm.$refs.tree.statsFlat = [parent]

      return vm.reload(false).then(() => {
        expect(query).to.have.been.calledThrice
        expect(query.secondCall.args[0].variables.filter).to.deep.equal({ status: 0, parent_id: null })
        expect(query.thirdCall.args[0].variables.filter).to.deep.equal({ status: 0, parent_id: 'parent' })
        expect(vm.items[0].children.map((item) => item.id)).to.deep.equal(['child'])
        expect(parent.open).to.equal(true)
      })
    })
  })

  it('updates the bulk menu after toggling the selection', () => {
    mountList({}, { 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const menu = () => wrapper.findComponent(ListActions)

      vm.$refs.tree.statsFlat = [{ _checked: false, data: { id: 'page-1' } }]

      return vm.$nextTick().then(() => {
        expect(menu().props('disabled')).to.equal(true)

        vm.toggle()
        return vm.$nextTick()
      }).then(() => {
        expect(vm.$refs.tree.statsFlat[0]._checked).to.equal(true)
        expect(menu().props('disabled')).to.equal(false)
      })
    })
  })

  it('opens access editing for selected pages', () => {
    mountList({}, { 'page:access': true, 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const page = { _checked: true, data: { id: 'page-1', has: 2, access: ['staff'] } }
      vm.$refs.tree.statsFlat = [page]
      vm.runAction('access')

      expect(modal.props).to.deep.equal({ ids: ['page-1'], access: ['staff'], descendants: 2 })
      close(false)

      // the access is only preselected if all pages share it
      vm.$refs.tree.statsFlat = [page, { _checked: true, data: { id: 'page-2', has: 0, access: null } }]
      vm.runAction('access')

      expect(modal.props).to.deep.equal({ ids: ['page-1', 'page-2'], access: undefined, descendants: 0 })
      close(false)
    })
  })

  it('opens bulk editing and access control for one page node', () => {
    mountList({}, { 'page:access': true, 'page:save': true, 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const node = { _checked: false, data: { id: 'page-1', has: 2 } }
      const selected = { _checked: true, data: { id: 'page-2', has: 0 } }
      vm.$refs.tree.statsFlat = [node, selected]

      vm.runAction('props', node)
      expect(modal.component).to.equal(PageBulkDialog)
      expect(modal.props).to.deep.equal({ count: 1, descendants: 2 })
      close(false)

      vm.runAction('access', node)
      expect(modal.props).to.deep.equal({ ids: ['page-1'], access: undefined, descendants: 2 })
      expect(selected._checked).to.equal(true)
      close(false)
    })
  })

  it('updates access indicators for one page node and its descendants', () => {
    mountList({}, { 'page:access': true, 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const root = { _checked: false, data: { id: 'page-1', access: null, restricted: false } }
      const child = { _checked: false, data: { id: 'page-2', access: null, restricted: false }, parent: root }
      const other = { _checked: true, data: { id: 'page-3', access: null, restricted: false } }
      vm.$refs.tree.statsFlat = [root, child, other]

      const done = vm.runAction('access', root)
      close({ access: [], descendants: true })

      // the dialog result is applied after its promise resolved
      cy.wrap(done).then(() => {
        expect(root.data.access).to.deep.equal([])
        expect(root.data.restricted).to.equal(true)
        expect(child.data.access).to.deep.equal([])
        expect(child.data.restricted).to.equal(true)
        expect(other.data.access).to.equal(null)
        expect(other.data.restricted).to.equal(false)
        expect(other._checked).to.equal(true)
      })
    })
  })

  it('updates missing tree fields after a page is saved in the detail view', () => {
    mountList({}, { 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const stat = { data: { id: 'page-1' } }
      const data = {
        cache: 15,
        domain: 'example.com',
        lang: 'de',
        name: 'Updated name',
        path: 'updated-path',
        status: 2,
        tag: 'updated-tag',
        theme: 'corporate',
        title: 'Updated title',
        to: '/target',
        type: 'landing',
      }
      vm.$refs.tree.statsFlat = [stat]

      emit('page', CHANGED, { id: 'page-1', ...data, content: [{ type: 'text' }] })

      return vm.$nextTick().then(() => {
        expect(stat.data).to.include(data)
        expect(stat.data).not.to.have.property('content')
      })
    })
  })

  it('inherits the parent theme and type when inserting a child page', () => {
    const mutate = cy.stub().resolves({ data: { addPage: { id: 'page-new' } } })

    mountList({}, { 'page:add': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const parent = {
        children: [],
        data: { id: 'page-parent', has: 0, theme: 'corporate', type: 'landing' },
        open: true,
      }
      vm.$refs.tree.getSiblings = () => [parent]

      return vm.insert(parent).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.include({
          parent: 'page-parent',
          ref: null,
        })
        expect(mutate.firstCall.args[0].variables.input).to.include({
          theme: 'corporate',
          type: 'landing',
        })
      })
    })
  })

  it('inherits the containing parent theme and type when inserting beside a page', () => {
    const mutate = cy.stub().resolves({ data: { addPage: { id: 'page-new' } } })

    mountList({}, { 'page:add': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const parent = {
        children: [],
        data: { id: 'page-parent', has: 1, theme: 'corporate', type: 'landing' },
      }
      const sibling = {
        data: { id: 'page-sibling', theme: 'editorial', type: 'article' },
        parent,
      }
      vm.$refs.tree.getSiblings = () => [sibling]

      return vm.insert(sibling, 0).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.include({
          parent: 'page-parent',
          ref: 'page-sibling',
        })
        expect(mutate.firstCall.args[0].variables.input).to.include({
          theme: 'corporate',
          type: 'landing',
        })
      })
    })
  })

  it('copies the page on the server and adds the copy to the tree', () => {
    const copy = {
      id: 'page-copy',
      parent_id: null,
      lang: 'en',
      source: 'en',
      stale: false,
      created_at: '2026-01-01 00:00:00',
      deleted_at: null,
      variant_deleted_at: null,
      editor: 'test@test.com',
      has: 2,
      restricted: false,
      latest: {
        id: 'version-copy',
        published: false,
        publish_at: null,
        data: JSON.stringify({ name: 'Source page', path: 'source-page_1234', lang: 'en', status: 0 }),
        editor: 'test@test.com',
        created_at: '2026-01-01 00:00:00',
      },
    }
    const query = cy.stub()
    query.onFirstCall().resolves({
      data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })
    query.onSecondCall().resolves({
      data: { pages: { data: [copy], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    })
    const mutate = cy.stub().resolves({ data: { copyPage: { id: 'page-copy' } } })

    mountList({}, { 'page:add': true, 'page:view': true }, { query, mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const parent = { data: { id: 'page-parent', has: 1 } }
      const target = { data: { id: 'page-target' }, parent }
      const add = cy.stub()
      vm.$refs.tree.getSiblings = () => [target]
      vm.$refs.tree.add = add
      vm.clip = { type: 'copy', stat: { data: { id: 'page-source' } } }
      // the clipboard page must still be in the tree
      vm.$refs.tree.statsFlat = [vm.clip.stat, target]

      return vm.paste(target, 1).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: 'page-source',
          parent: 'page-parent',
          ref: null,
        })

        expect(query.secondCall.args[0].variables).to.deep.include({ lang: 'en', trashed: 'WITH' })
        expect(query.secondCall.args[0].variables.filter).to.deep.include({ id: ['page-copy'] })
        expect(add).to.have.been.calledOnce
        expect(add.firstCall.args[0]).to.include({ id: 'page-copy', name: 'Source page' })
        expect(add.firstCall.args[2]).to.equal(1)
        expect(parent.data.has).to.equal(4)
      })
    })
  })

  it('loads the children of a collapsed page incl. the copy without fetching the copy', () => {
    const mutate = cy.stub().resolves({ data: { copyPage: { id: 'page-copy' } } })

    mountList({}, { 'page:add': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const target = { open: false, children: [], data: { id: 'page-target', has: 0 }, parent: null }
      const load = cy.stub(vm, 'load')
      const pages = cy.spy(vm, 'pages')
      vm.$refs.tree.getSiblings = () => [target]
      vm.clip = { type: 'copy', stat: { data: { id: 'page-source', has: 2 } } }
      // the clipboard page must still be in the tree
      vm.$refs.tree.statsFlat = [vm.clip.stat, target]

      return vm.paste(target, null).then(() => {
        expect(pages).not.to.have.been.called
        expect(load).to.have.been.calledOnceWith(target)
        expect(target.data.has).to.equal(3)
      })
    })
  })

  it('cuts the focused page with Ctrl+X and Cmd+X', () => {
    mountList({}, { 'page:view': true, 'page:move': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const cut = (opts) => {
        vm.clip = null
        vm.$refs.tree.activeDescendant = { data: { id: 'p1' } }
        wrapper.find('.draggable-stub').element.dispatchEvent(
          new KeyboardEvent('keydown', { key: 'x', bubbles: true, cancelable: true, ...opts })
        )
        return vm.clip?.type
      }

      expect(cut({ ctrlKey: true })).to.equal('cut')
      expect(cut({ metaKey: true })).to.equal('cut')
      expect(cut({ metaKey: true, shiftKey: true })).to.equal(undefined)
    })
  })

  it('selects and deletes the focused page with Space and Delete', () => {
    // pending, so the page isn't marked as trashed
    const mutate = cy.stub().returns(new Promise(() => {}))

    mountList({}, { 'page:view': true, 'page:drop': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const stat = { data: { id: 'p1', lang: 'en', source: 'en' } }
      const press = (key, opts = {}) => {
        const ev = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...opts })
        wrapper.find('.draggable-stub').element.dispatchEvent(ev)
        return ev.defaultPrevented
      }

      const run = cy.spy(vm, 'runAction')
      vm.$refs.tree.activeDescendant = stat

      expect(press(' ')).to.equal(true)
      expect(stat._checked).to.equal(true)
      expect(press(' ', { repeat: true })).to.equal(false) // holding Space doesn't toggle repeatedly
      expect(stat._checked).to.equal(true)
      expect(press('Delete')).to.equal(true)
      expect(run).to.have.been.calledOnceWith('drop', stat)
      expect(mutate).to.have.been.calledOnce

      // Backspace only deletes on macOS like in the file and element lists
      press('Backspace')
      expect(mutate.callCount).to.equal(isMac ? 2 : 1)

      // pages already in the trash aren't trashed again
      mutate.resetHistory()
      stat.data.deleted_at = '2026-01-01 00:00:00'
      press('Delete')
      expect(mutate).not.to.have.been.called
    })
  })

  it('clears the cut state after the page is pasted successfully', () => {
    const mutate = cy.stub().resolves({ data: { movePage: { id: 'page-cut' } } })

    mountList({}, { 'page:move': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const source = { data: { id: 'page-cut', has: 0 }, parent: null }
      const target = { data: { id: 'page-target' }, parent: null }
      const move = cy.stub()
      vm.$refs.tree.statsFlat = [source, target]
      const [sourceStat, targetStat] = vm.$refs.tree.statsFlat
      vm.$refs.tree.getSiblings = () => vm.$refs.tree.statsFlat
      vm.$refs.tree.move = move

      vm.cut(sourceStat)

      return vm.move(targetStat, 1).then((success) => {
        expect(success).to.equal(true)
        expect(sourceStat).not.to.have.property('cut')
        expect(vm.clip).to.equal(null)
        expect(move).to.have.been.calledOnceWith(sourceStat, null, 1)
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: 'page-cut',
          parent: null,
          ref: null,
        })
      })
    })
  })

  it('keeps the cut state when pasting the page fails', () => {
    const mutate = cy.stub().rejects(new Error('Move failed'))

    mountList({}, { 'page:move': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const source = { data: { id: 'page-cut', has: 0 }, parent: null }
      const target = { data: { id: 'page-target' }, parent: null }
      const move = cy.stub()
      vm.$refs.tree.statsFlat = [source, target]
      const [sourceStat, targetStat] = vm.$refs.tree.statsFlat
      vm.$refs.tree.getSiblings = () => vm.$refs.tree.statsFlat
      vm.$refs.tree.move = move

      vm.cut(sourceStat)

      return vm.move(targetStat, 1).then((success) => {
        expect(success).to.equal(false)
        expect(sourceStat.cut).to.equal(true)
        expect(toRaw(vm.clip?.stat)).to.equal(toRaw(sourceStat))
        expect(move).not.to.have.been.called
      })
    })
  })

  it('pastes copied pages only with page:add and cut pages only with page:move', () => {
    mountList({}, { 'page:view': true, 'page:add': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const stat = { data: { id: 'page-1' } }

      vm.paste = cy.stub()
      vm.move = cy.stub()

      vm.clip = { type: 'copy', stat: { data: { id: 'page-2' } } }
      expect(vm.menus.map((menu) => menu.label)).to.deep.equal(['Paste', 'Insert'])
      vm.pasteAction?.(stat, 1)
      expect(vm.paste).to.have.been.calledOnceWith(stat, 1)

      vm.clip = { type: 'cut', stat: { data: { id: 'page-2' } } }
      expect(vm.pasteAction).to.equal(null)
      expect(vm.menus.map((menu) => menu.label)).to.deep.equal(['Insert'])
      vm.pasteAction?.(stat, 1)
      expect(vm.move).not.to.have.been.called
    })
  })

  it('moves the reordered page before its next sibling', () => {
    const mutate = cy.stub().resolves({ data: { movePage: { id: 'page-1' } } })

    mountList({}, { 'page:view': true, 'page:move': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const parent = { data: { id: 'page-0' } }
      const first = { data: { id: 'page-1' }, parent }
      const second = { data: { id: 'page-2' }, parent }

      vm.$refs.tree.getSiblings = () => [first, second]
      vm.$refs.tree.activeDescendant = first

      vm.reorder({ key: 'ArrowUp' })

      return vm.$nextTick().then(() => {
        expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: 'page-1', parent: 'page-0', ref: 'page-2' })
      })
    })
  })

  it('tracks the selection state of the tree reactively', () => {
    mountList({}, { 'page:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      expect(vm.isChecked).to.equal(false)
      expect(vm.allChecked).to.equal(false)

      vm.$refs.tree.statsFlat = [
        { _checked: true, data: { id: 'page-1' } },
        { _checked: false, data: { id: 'page-2' } }
      ]
      expect(vm.isChecked).to.equal(true)
      expect(vm.allChecked).to.equal(false)

      vm.$refs.tree.statsFlat[1]._checked = true
      expect(vm.allChecked).to.equal(true)

      vm.$refs.tree.statsFlat.forEach((stat) => (stat._checked = false))
      expect(vm.isChecked).to.equal(false)
      expect(vm.allChecked).to.equal(false)
    })
  })

  it('clears the selected page subtree with cache:clear permission', () => {
    const mutate = cy.stub().resolves({ data: { clearCache: 3 } })

    mountList({}, { 'cache:clear': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      return vm.runAction('clear', { data: { id: 'page-1' } }).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({ ids: ['page-1'] })
      })
    })
  })

  it('does not clear page caches without cache:clear permission', () => {
    const mutate = cy.stub().resolves({ data: { clearCache: 1 } })

    mountList({}, { 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm

      vm.runAction('clear', { data: { id: 'page-1' } })
      expect(mutate).not.to.have.been.called
    })
  })

  it('saves properties for one page node without changing the selection', () => {
    const mutate = cy.stub().resolves({
      data: {
        bulkPage: {
          ids: ['page-1', 'page-3'],
          latest: '{"page-1":"v2","page-3":"v4"}',
          data: '{"status":0}',
          failed: 0,
        },
      },
    })

    mountList({}, { 'page:save': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const node = { _checked: false, data: { id: 'page-1', lang: 'en', status: 1, has: 2, latest_id: 'v1', editor: 'me' } }
      const selected = { _checked: true, data: { id: 'page-2', status: 1, has: 0 } }
      // descendant without a variant in the saved language, which shows its source variant
      const missing = { _checked: false, data: { id: 'page-3', lang: 'de', source: 'de', status: 1, latest_id: 'v3' } }
      vm.$refs.tree.statsFlat = [node, selected, missing]
      const saving = vm.runAction('props', node)
      close({ input: { status: 0 }, descendants: true })

      return saving.then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: ['page-1'],
          input: { status: 0 },
          descendants: true,
          lang: 'en',
        })
        expect(node.data).to.include({ status: 0, latest_id: 'v2', editor: 'me' })
        expect(missing.data).to.include({ status: 1, latest_id: 'v3', lang: 'de' })
        expect(selected._checked).to.equal(true)
      })
    })
  })

  it('refreshes the translation counts after replacing an AI draft', () => {
    const mutate = cy.stub().resolves({
      data: { bulkPage: { ids: ['page-1'], latest: '{"page-1":"v2"}', data: '{"status":0}', failed: 0 } },
    })

    mountList({}, { 'page:save': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const node = { _checked: true, data: { id: 'page-1', lang: 'en', status: 1, editor: AI_EDITOR } }
      vm.$refs.tree.statsFlat = [node]
      const saving = vm.runAction('props')
      close({ input: { status: 0 }, descendants: false })

      return saving.then(() => {
        expect(node.data.status).to.equal(0)
        expect(node._checked).to.equal(false)
        expect(wrapper.findComponent(PageListItems).emitted('changed')).to.have.length(1)
      })
    })
  })

  it('changes the language of the source variants separately', () => {
    const mutate = cy.stub().resolves({
      data: { bulkPage: { ids: ['page-1'], latest: '{}', data: '{}', failed: 1 } },
    })

    mountList({}, { 'page:save': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const node = { _checked: false, data: { id: 'page-1', status: 1, has: 0 } }
      const add = cy.stub(vm.messages, 'add')
      vm.$refs.tree.statsFlat = [node]
      const saving = vm.runAction('props', node)
      close({ input: { status: 0, lang: 'de' }, descendants: false })

      return saving.then(() => {
        expect(mutate).to.have.been.calledTwice
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: ['page-1'],
          input: { status: 0 },
          descendants: false,
          lang: 'en',
        })
        expect(mutate.secondCall.args[0].variables).to.deep.equal({
          id: ['page-1'],
          input: { lang: 'de' },
          descendants: false,
          lang: null,
        })
        expect(add).to.have.been.calledWith('2 pages could not be updated', 'info')
      })
    })
  })

  it('refetches the rows after changing only the source language', () => {
    const mutate = cy.stub().resolves({
      data: { bulkPage: { ids: ['page-1'], latest: '{}', data: '{}', failed: 0 } },
    })
    const query = cy.stub().callsFake(({ variables }) => Promise.resolve({
      data: { pages: { data: (variables.filter?.id || []).map((id) => ({
        id, parent_id: null, lang: 'de', source: 'de', has: false, editor: 'me', created_at: '2026-01-01 00:00:00',
        updated_at: '2026-01-01 00:00:00', latest: null
      })), paginatorInfo: { currentPage: 1, lastPage: 1 } } }
    }))

    mountList({}, { 'page:save': true, 'page:view': true }, { mutate, query }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const node = { _checked: false, data: { id: 'page-1', lang: 'en', source: 'en', has: 0 } }
      vm.$refs.tree.statsFlat = [node]
      query.resetHistory()
      const saving = vm.runAction('props', node)
      close({ input: { lang: 'de' }, descendants: false })

      return saving.then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(query).to.have.been.calledOnce
        expect(query.firstCall.args[0].variables.filter.id).to.deep.equal(['page-1'])
        expect(node.data).to.include({ source: 'de' })
      })
    })
  })

  it('marks the whole subtree as trashed when dropping a page', () => {
    const mutate = cy.stub().resolves({ data: { dropPage: [{ id: 'page-1' }] } })

    mountList({ filter: { trashed: 'WITH' } }, { 'page:drop': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const grandchild = { data: { id: 'page-3' }, children: [] }
      const child = { data: { id: 'page-2' }, children: [grandchild] }
      const root = { data: { id: 'page-1', lang: 'en', source: 'en' }, children: [child] }

      vm.runAction('drop', root)

      cy.wrap(null).should(() => {
        expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1'] })
        expect([root, child, grandchild].every((stat) => stat.data.deleted_at)).to.equal(true)
      })
    })
  })

  it('saves selected page status through one bulk mutation', () => {
    const mutate = cy.stub().resolves({ data: { bulkPage: { ids: ['page-1', 'page-2'] } } })

    mountList({}, { 'page:save': true, 'page:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(PageListItems).vm
      const stats = [
        { _checked: true, data: { id: 'page-1', status: 1 } },
        { _checked: true, data: { id: 'page-2', status: 1 } },
      ]
      vm.$refs.tree.statsFlat = stats

      return vm.runAction('disable').then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: ['page-1', 'page-2'],
          input: { status: 0 },
          descendants: undefined,
          lang: 'en',
        })
        expect(stats.map((stat) => stat.data.status)).to.deep.equal([0, 0])
      })
    })
  })

  describe('language variants', () => {
    function variant(id, lang, source = 'en', extra = {}) {
      return { _checked: true, data: { id, lang, source, name: id, path: id, published: false, has: 0, ...extra } }
    }

    it('shows the language selector with the last chosen language', () => {
      mountList({}, { 'page:view': true }, {}, 'fr').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        expect(vm.$.proxy.lang).to.equal('fr')
        expect(wrapper.findComponent(PageLangSelect).vm.items.map((l) => l.value)).to.deep.equal(['en', 'de', 'fr'])
      })
      cy.get('.lang-select').should('exist')
    })

    it('falls back to the default language when the chosen one is not available', () => {
      mountList({}, { 'page:view': true }, {}, 'xx').then(({ wrapper }) => {
        expect(wrapper.findComponent(PageListItems).vm.$.proxy.lang).to.equal('en')
      })
    })

    it('fetches the pages in the current language', () => {
      const query = cy.stub().resolves({
        data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
      })

      mountList({}, { 'page:view': true }, { query }, 'de').then(() => {
        cy.wrap(query).should('have.been.called')
        cy.wrap(null).should(() => {
          expect(query.firstCall.args[0].variables.lang).to.equal('de')
        })
      })
    })

    it('publishes selected rows with French as current language', () => {
      const mutate = cy.stub().resolves({ data: { pubPage: [{ id: 'page-1' }] } })

      mountList({}, { 'page:publish': true, 'page:view': true }, { mutate }, 'fr').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const french = variant('page-1', 'fr')
        const missing = variant('page-2', 'en')
        vm.$refs.tree.statsFlat = [french, missing]

        expect(vm.missing(french.data)).to.equal(false)
        expect(vm.missing(missing.data)).to.equal(true)

        return vm.runAction('publish').then(() => {
          expect(mutate).to.have.been.calledOnce
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1'], lang: 'fr' })
          expect(french.data.published).to.equal(true)
          expect(french.data.publish_at).to.equal(null)
          expect(missing.data.published).to.equal(false)
          expect(missing._checked).to.equal(true)
        })
      })
    })

    it('dims rows without a variant in the current language and offers to create it', () => {
      const query = cy.stub().resolves({
        data: {
          pages: {
            data: [
              {
                id: 'page-1', parent_id: null, lang: 'en', source: 'en', stale: false,
                created_at: '2026-01-01 00:00:00', deleted_at: null, variant_deleted_at: null,
                editor: 'test@test.com', has: 0, restricted: false,
                latest: { id: 'v1', published: true, publish_at: null, editor: 'test@test.com', created_at: '2026-01-01 00:00:00',
                  data: JSON.stringify({ name: 'Home', path: 'home', lang: 'en', status: 1 }) },
              },
            ],
            paginatorInfo: { currentPage: 1, lastPage: 1 },
          },
        },
      })
      const mutate = cy.stub().resolves({
        data: {
          addPageVariant: {
            id: 'page-1', parent_id: null, lang: 'fr', source: 'en', stale: false,
            created_at: '2026-01-01 00:00:00', deleted_at: null, variant_deleted_at: null,
            editor: 'test@test.com', has: 0, restricted: false,
            latest: { id: 'v2', published: false, publish_at: null, editor: 'test@test.com', created_at: '2026-01-01 00:00:00',
              data: JSON.stringify({ name: 'Home', path: 'home', lang: 'fr', status: 1 }) },
          },
        },
      })

      mountList({}, { 'page:add': true, 'page:view': true }, { query, mutate }, 'fr').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        cy.wrap(null).should(() => expect(vm.items).to.have.length(1))
        cy.then(() => {
          const stat = { data: { ...vm.items[0] } }
          expect(vm.missing(stat.data)).to.equal(true)

          return vm.createLang(stat).then(() => {
            expect(mutate.firstCall.args[0].variables).to.deep.include({ id: 'page-1', lang: 'fr' })
            expect(stat.data.lang).to.equal('fr')
            expect(vm.missing(stat.data)).to.equal(false)
          })
        })
      })
    })

    it('restores a trashed language instead of creating it', () => {
      const query = cy.stub().resolves({
        data: {
          pages: {
            data: [
              {
                id: 'page-1', parent_id: null, lang: 'en', source: 'en', stale: false,
                created_at: '2026-01-01 00:00:00', deleted_at: null, variant_deleted_at: null,
                editor: 'test@test.com', has: 0, restricted: false, variants: [{ state: 'trashed' }],
                latest: { id: 'v1', published: true, publish_at: null, editor: 'test@test.com', created_at: '2026-01-01 00:00:00',
                  data: JSON.stringify({ name: 'Home', path: 'home', lang: 'en', status: 1 }) },
              },
            ],
            paginatorInfo: { currentPage: 1, lastPage: 1 },
          },
        },
      })
      const mutate = cy.stub().resolves({ data: { keepPageVariant: [{ id: 'page-1' }] } })

      mountList({}, { 'page:keep': true, 'page:view': true }, { query, mutate }, 'fr').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        cy.wrap(null).should(() => expect(vm.items).to.have.length(1))
        cy.then(() => {
          const stat = { _checked: true, data: { ...vm.items[0] } }
          expect(stat.data.variant_trashed).to.equal(true)
          expect(vm.restorable(stat.data)).to.equal(true)

          vm.$refs.tree.statsFlat = [stat]
          expect(count(vm, 'keep-lang')).to.equal(1)

          vm.runAction('keep-lang', stat)
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1'], lang: 'fr' })
          expect(mutate.firstCall.args[0].mutation.loc.source.body).to.contain('keepPageVariant(id: $id, lang: $lang)')
        })
      })
    })

    it('queues the translation of a created language if the user can translate', () => {
      const query = cy.stub().resolves({
        data: {
          pages: {
            data: [
              {
                id: 'page-1', parent_id: null, lang: 'en', source: 'en', stale: false,
                created_at: '2026-01-01 00:00:00', deleted_at: null, variant_deleted_at: null,
                editor: 'test@test.com', has: 0, restricted: false,
                latest: { id: 'v1', published: true, publish_at: null, editor: 'test@test.com', created_at: '2026-01-01 00:00:00',
                  data: JSON.stringify({ name: 'Home', path: 'home', lang: 'en', status: 1 }) },
              },
            ],
            paginatorInfo: { currentPage: 1, lastPage: 1 },
          },
        },
      })
      const mutate = cy.stub()
      mutate.onFirstCall().resolves({
        data: {
          addPageVariant: {
            id: 'page-1', parent_id: null, lang: 'fr', source: 'en', stale: true,
            created_at: '2026-01-01 00:00:00', deleted_at: null, variant_deleted_at: null,
            editor: 'test@test.com', has: 0, restricted: false,
            latest: { id: 'v2', published: false, publish_at: null, editor: 'test@test.com', created_at: '2026-01-01 00:00:00',
              data: JSON.stringify({ name: 'Home', path: 'home', lang: 'fr', status: 1 }) },
          },
        },
      })
      mutate.resolves({ data: { translatePage: { id: 'b1', total: 1 } } })

      mountList({}, { 'page:add': true, 'page:view': true, 'page:save': true, 'text:translate': true }, { query, mutate }, 'fr').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        cy.wrap(null).should(() => expect(vm.items).to.have.length(1))
        cy.then(() => {
          const stat = { data: { ...vm.items[0] } }

          return vm.createLang(stat).then(() => {
            expect(mutate).to.have.been.calledTwice
            expect(mutate.firstCall.args[0].variables).to.deep.include({ id: 'page-1', lang: 'fr' })
            expect(mutate.secondCall.args[0].variables).to.deep.equal({ id: ['page-1'], lang: ['fr'] })
            expect(vm.translationStore.has('page-1', 'fr')).to.equal(true)
          })
        })
      })
    })

    it('bulk deletes a language and skips and reports the source variants', () => {
      const query = cy.stub().resolves({
        data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } }
      })
      const mutate = cy.stub().resolves({ data: { dropPageVariant: [{ id: 'page-1' }] } })

      mountList({}, { 'page:drop': true, 'page:view': true }, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const german = variant('page-1', 'de')
        const source = variant('page-2', 'de', 'de')
        const missing = variant('page-3', 'en')
        const ask = cy.stub().resolves(true)
        vm.confirm.ask = ask
        vm.$refs.tree.statsFlat = [german, source, missing]

        return Promise.resolve(vm.runAction('drop-lang')).then(() => {
          expect(ask).to.have.been.calledOnce
          expect(ask.firstCall.args[1]).to.contain('1 page')
          expect(ask.firstCall.args[3]).to.contain('1 page in its source language is skipped')
          expect(mutate).to.have.been.calledOnce
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1'], lang: 'de' })
          expect(mutate.firstCall.args[0].mutation.loc.source.body).to.contain('dropPageVariant(id: $id, lang: $lang)')
        })
      })
    })

    it('counts the pages to translate and the stale variants', () => {
      mountList({}, { 'page:add': true, 'page:save': true, 'text:translate': true, 'page:view': true }, {}, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.$refs.tree.statsFlat = [
          variant('page-1', 'de', 'en', { stale: true }),
          variant('page-2', 'de', 'de'),
          variant('page-3', 'en'),
          variant('page-4', 'en', 'en', { deleted_at: '2026-01-01 00:00:00' })
        ]


        // source pages can be translated into other languages, the server skips the source language
        expect(count(vm, 'translate')).to.equal(3)
        expect(count(vm, 'ignore-changes')).to.equal(1)
      })
    })

    it('offers publishing a page only with the permission for the shown language', () => {
      mountList({}, { 'page:view': true, 'page:publish': true }, {}, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const german = variant('page-1', 'de')
        vm.$refs.tree.statsFlat = [german]

        expect(keys(vm, german.data)).to.include('publish')
        expect(count(vm, 'publish')).to.equal(1)

        // the item menu used the permission without the language before
        vm.user.me.langs = ['en']

        expect(keys(vm, german.data)).not.to.include('publish')
        expect(count(vm, 'publish')).to.equal(0)
      })
    })

    it('offers variant actions only with the permissions for them', () => {
      mountList({}, { 'page:view': true }, {}, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const german = variant('page-1', 'de', 'en', { stale: true })
        vm.$refs.tree.statsFlat = [german]


        expect(count(vm, 'ignore-changes')).to.equal(0)
        expect(count(vm, 'drop-lang')).to.equal(0)
        expect(count(vm, 'purge-lang')).to.equal(0)
        expect(keys(vm, german.data, 'lang')).to.be.empty

        vm.user.me.permission = { 'page:view': true, 'page:drop': true }

        expect(count(vm, 'drop-lang')).to.equal(1)
        expect(keys(vm, german.data, 'lang')).to.not.be.empty
        expect(keys(vm, { ...german.data, variant_deleted_at: '2026-01-01 00:00:00' }, 'lang')).to.be.empty
        expect(keys(vm, variant('page-2', 'de', 'de').data, 'lang')).to.be.empty
      })
    })

    it('purges whole pages in their source language and variants in the others', () => {
      mountList({}, { 'page:view': true, 'page:purge': true }, {}, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const german = variant('page-1', 'de', 'en')
        const source = variant('page-2', 'de', 'de')
        const trashed = variant('page-3', 'en', 'en', { variant_trashed: true })
        const missing = variant('page-4', 'en')
        vm.$refs.tree.statsFlat = [german, source, trashed, missing]


        expect(count(vm, 'purge')).to.equal(1)
        expect(count(vm, 'purge-lang')).to.equal(2)
        expect(keys(vm, trashed.data, 'lang')).to.not.be.empty
        expect(keys(vm, missing.data, 'lang')).to.be.empty
      })
    })

    it('deletes and purges whole pages only in their source language', () => {
      const mutate = cy.stub().resolves({ data: { dropPage: [{ id: 'page-1' }] } })
      const perms = { 'page:drop': true, 'page:purge': true, 'page:view': true }

      mountList({}, perms, { mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const add = cy.stub(vm.messages, 'add')
        const source = variant('page-1', 'de', 'de')
        const translated = variant('page-2', 'de')
        vm.$refs.tree.statsFlat = [source, translated]

        expect(count(vm, 'drop')).to.equal(1)
        expect(count(vm, 'purge')).to.equal(1)

        vm.runAction('drop', translated)
        expect(mutate).not.to.have.been.called
        expect(add).to.have.been.calledOnce.and.calledWithMatch(/source language only/, 'info')

        return Promise.resolve(vm.runAction('purge', translated)).then(() => {
          expect(mutate).not.to.have.been.called

          return vm.runAction('drop')
        }).then(() => {
          expect(mutate).to.have.been.calledOnce
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1'] })
        })
      })
    })

    it('opens the translate dialog with the current language', () => {
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, {}, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.$refs.tree.statsFlat = [variant('page-1', 'de'), variant('page-2', 'de', 'de')]
        vm.runAction('translate')

        expect(modal.component).to.equal(TranslateDialog)
        // pages with different source languages can be translated into all languages
        expect(modal.props).to.deep.include({ count: 2, langs: ['de'], sources: [] })
        close(false)
      })
    })

    it('fetches the languages the selected pages need translations in', () => {
      const perms = { 'page:add': true, 'page:save': true, 'text:translate': true, 'page:view': true }
      const query = cy.stub().resolves({ data: { pages: { data: [
        { id: 'page-1', variants: [
          { lang: 'en', source: true, state: 'current' },
          { lang: 'de', source: false, state: 'current' },
          { lang: 'fr', source: false, state: 'missing' }
        ] },
        { id: 'page-2', variants: [
          { lang: 'en', source: false, state: 'trashed' },
          { lang: 'de', source: true, state: 'current' },
          { lang: 'fr', source: false, state: 'current' }
        ] }
      ] } } })

      mountList({}, perms, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.$refs.tree.statsFlat = [variant('page-1', 'de'), variant('page-2', 'de', 'de')]
        vm.runAction('translate')

        expect(modal.props.pending).to.equal(null)

        cy.wrap(modal).its('props.pending').should('deep.equal', ['fr']).then(() => {
          expect(query).to.have.been.calledWithMatch({ variables: { filter: { id: ['page-1', 'page-2'] } } })
          close(false)
        })
      })
    })

    it('enables only stale languages if the user can not add pages', () => {
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }
      const query = cy.stub().resolves({ data: { pages: { data: [
        { id: 'page-1', variants: [
          { lang: 'en', source: true, state: 'current' },
          { lang: 'de', source: false, state: 'stale' },
          { lang: 'fr', source: false, state: 'missing' }
        ] }
      ] } } })

      mountList({}, perms, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.runAction('translate', variant('page-1', 'de'))

        cy.wrap(modal).its('props.pending').should('deep.equal', ['de']).then(() => close(false))
      })
    })

    it('enables all languages if the needed ones can not be fetched', () => {
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }
      const query = cy.stub().rejects(new Error('offline'))

      mountList({}, perms, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.runAction('translate', variant('page-1', 'de'))

        cy.wrap(modal).its('props.pending').should('deep.equal', ['en', 'de', 'fr']).then(() => close(false))
      })
    })

    it('checks no language if the current one is the source of all pages', () => {
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, {}, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.runAction('translate', variant('page-1', 'de', 'de'))

        expect(modal.component).to.equal(TranslateDialog)
        expect(modal.props).to.deep.include({ count: 1, langs: [], sources: ['de'] })
        close(false)
      })
    })

    it('bulk translates the pages and polls the progress', () => {
      const progress = { total: 2, done: 2, failed: 0 }
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: progress } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))
      const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 2 } } })
      const perms = { 'page:add': true, 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const add = cy.spy(vm.messages, 'add')
        vm.$refs.tree.statsFlat = [variant('page-1', 'de'), variant('page-2', 'de', 'de'), variant('page-3', 'en')]
        const translating = vm.runAction('translate')
        close(['de'])

        return translating.then(() => {
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1', 'page-2', 'page-3'], lang: ['de'] })
          expect(query).to.have.been.calledWithMatch({ variables: { batch: 'batch-1' }, fetchPolicy: 'no-cache' })
          expect(vm.progress).to.equal(null)
          expect(add).to.have.been.calledWithMatch(/Translation finished/, 'success')
        })
      })
    })

    it('reports already running bulk translations', () => {
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: { total: 0, done: 0, failed: 0 } } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))
      const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 0 } } })
      const perms = { 'page:add': true, 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const add = cy.spy(vm.messages, 'add')
        vm.$refs.tree.statsFlat = [variant('page-1', 'en')]
        const translating = vm.runAction('translate')
        close(['de'])

        return translating.then(() => {
          expect(query).not.to.have.been.calledWithMatch({ variables: { batch: 'batch-1' } })
          expect(vm.progress).to.equal(null)
          expect(add).to.have.been.calledWithMatch(/Nothing to translate/, 'info')
        })
      })
    })

    it('refetches many rows in parallel chunks of 100 ids', () => {
      const query = cy.stub().callsFake(({ variables }) => {
        // every 10th page doesn't match the filter anymore
        const ids = (variables.filter.id || []).filter((id) => !id.endsWith('0'))
        return Promise.resolve({
          data: {
            pages: {
              data: ids.map((id) => ({ id, lang: 'de', source: 'en', name: id + '-new', has: 5 })),
              paginatorInfo: { currentPage: 1, lastPage: 1 }
            }
          }
        })
      })

      mountList({}, { 'page:view': true }, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const stats = Array.from({ length: 250 }, (_, idx) => variant('page-' + idx, 'en', 'en', { has: 2 }))
        const remove = cy.spy(vm.$refs.tree, 'remove')
        vm.$refs.tree.statsFlat = stats
        query.resetHistory()

        return vm.refetch(stats).then(() => {
          expect(query).to.have.been.calledThrice
          expect(query.getCalls().map((call) => call.args[0].variables.filter.id.length)).to.deep.equal([100, 100, 50])
          expect(query.getCalls().map((call) => call.args[0].variables.limit)).to.deep.equal([100, 100, 50])
          expect(query.thirdCall.args[0].variables.filter.id[0]).to.equal('page-200')
          expect(stats[1].data).to.deep.include({ name: 'page-1-new', lang: 'de', has: 2 })
          expect(stats[1]._checked).to.equal(false)
          expect(stats[249].data.name).to.equal('page-249-new')
          expect(remove).to.have.callCount(25)
          expect(remove).to.have.been.calledWith(stats[10])
        })
      })
    })

    it('keeps the rows of failed chunks unchanged', () => {
      const query = cy.stub().callsFake(({ variables }) => {
        const ids = variables.filter.id || []
        return ids[0] === 'page-100'
          ? Promise.reject(new Error('failed'))
          : Promise.resolve({
              data: {
                pages: {
                  data: ids.map((id) => ({ id, lang: 'de', source: 'en', name: id + '-new' })),
                  paginatorInfo: { currentPage: 1, lastPage: 1 }
                }
              }
            })
      })

      mountList({}, { 'page:view': true }, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const stats = Array.from({ length: 150 }, (_, idx) => variant('page-' + idx, 'en'))
        const remove = cy.spy(vm.$refs.tree, 'remove')
        vm.$refs.tree.statsFlat = stats

        return vm.refetch(stats).then(() => {
          expect(stats[0].data.name).to.equal('page-0-new')
          expect(stats[100].data.name).to.equal('page-100')
          expect(stats[100]._checked).to.equal(true)
          expect(remove).not.to.have.been.called
        })
      })
    })

    it('refreshes only the translated rows after the translation finished', () => {
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: { total: 1, done: 1, failed: 0 } } }
        : {
            data: {
              pages: {
                data: (variables.filter.id || []).map((id) => ({ id, lang: 'de', source: 'en', name: id + '-de' })),
                paginatorInfo: { currentPage: 1, lastPage: 1 }
              }
            }
          }
      ))
      const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 1 } } })
      const perms = { 'page:add': true, 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const translated = variant('page-1', 'en')
        const other = variant('page-2', 'en')
        const reload = cy.spy(vm, 'reload')
        vm.$refs.tree.statsFlat = [translated, other]

        const translating = vm.runAction('translate', translated)
        query.resetHistory()

        // the translation store emits the "translated" event without websockets
        close(['de'])

        return translating.then(() => {
          cy.wrap(null).should(() => {
            const fetches = query.getCalls().filter((call) => !call.args[0].variables.batch)

            expect(reload).not.to.have.been.called
            expect(fetches).to.have.length(1)
            expect(fetches[0].args[0].variables.filter.id).to.deep.equal(['page-1'])
            expect(translated.data).to.deep.include({ name: 'page-1-de', lang: 'de' })
            expect(other.data.name).to.equal('page-2')
            // the page counts refresh themselves throttled on the "translated" event
            expect(wrapper.findComponent(PageListItems).emitted('changed')).to.be.undefined
          })
        })
      })
    })

    it('marks the pages which are translated right now', () => {
      const mutate = cy.stub()
      mutate.onFirstCall().resolves({ data: { translatePage: { id: 'batch-1', total: 2 } } })
      mutate.onSecondCall().resolves({ data: { translatePage: { id: 'batch-2', total: 1 } } })
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: { total: 2, done: 0, failed: 0 } } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.runAction('translate', variant('page-1', 'de'))
        close(['de', 'fr'])
        cy.wrap(vm).its('translationStore.batches').should('have.length', 1)

        // another batch translating the same page again is allowed and merged into the marker
        cy.then(() => {
          vm.runAction('translate', variant('page-1', 'de'))
          close(['fr', 'it'])
        })
        cy.wrap(vm).its('translationStore.batches').should('have.length', 2)
        cy.then(() => {
          expect(vm.translationStore.langsOf('page-1')).to.deep.equal(['de', 'fr', 'it'])
          expect(vm.translationStore.has('page-2')).to.equal(false)
        })
      })
    })

    it('shows the translation progress until all translations are finished', () => {
      const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 3 } } })
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: { total: 3, done: 1, failed: 0 } } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        // polling continues until the batch is removed from the store, so the promise isn't awaited
        vm.runAction('translate', variant('page-1', 'de'))
        close(['de'])
        cy.wrap(vm).its('progress').should('deep.include', { total: 3, done: 1, failed: 0 })
      })
      cy.get('.translate-progress').should('contain', 'Translating 1 of 3')
    })

    it('runs several translation batches at once and sums up their progress', () => {
      const mutate = cy.stub()
      mutate.onFirstCall().resolves({ data: { translatePage: { id: 'batch-1', total: 3 } } })
      mutate.onSecondCall().resolves({ data: { translatePage: { id: 'batch-2', total: 2 } } })
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: variables.batch === 'batch-1' ? { total: 3, done: 1, failed: 0 } : { total: 2, done: 0, failed: 1 } } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.runAction('translate', variant('page-1', 'de'))
        close(['de'])
        vm.runAction('translate', variant('page-2', 'de'))
        close(['fr'])

        cy.wrap(vm).its('progress').should('deep.equal', { total: 5, done: 1, failed: 1 })
        cy.then(() => {
          expect(mutate).to.have.been.calledTwice
          expect(vm.translationStore.has('page-2', 'fr')).to.equal(true)
          expect(vm.translationStore.has('page-2', 'de')).to.equal(false)
        })
      })
    })

    it('keeps the translation progress after leaving and returning to the list', () => {
      const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 3 } } })
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: { total: 3, done: 2, failed: 0 } } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))
      const perms = { 'page:save': true, 'text:translate': true, 'page:view': true }

      mountList({}, perms, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.runAction('translate', variant('page-1', 'de'))
        close(['de'])
        cy.wrap(vm).its('progress').should('deep.include', { done: 2 })
      })
      cy.then(() => {
        const stored = JSON.parse(sessionStorage.getItem('cms-translations'))
        expect(stored).to.have.length(1)
        expect(stored[0]).to.deep.include({ id: 'batch-1', total: 3, done: 2, ids: ['page-1'], langs: ['de'] })
      })

      // a new store (e.g. after reloading the tab) restores the batches of the session
      mountList({}, perms, { query, mutate }, 'de')
      cy.get('.translate-progress').should('contain', 'Translating 2 of 3')
    })

    it('shows the translation state of each language in the language selector', () => {
      const query = cy.stub().callsFake(({ query: doc }) => Promise.resolve(
        doc.loc.source.body.includes('pageTranslationStates')
          ? {
              data: {
                pageTranslationStates: [
                  { lang: 'en', stale: 0, missing: 0, ai: 0 },
                  { lang: 'de', stale: 3, missing: 1, ai: 0 },
                  { lang: 'fr', stale: 0, missing: 0, ai: 2 }
                ]
              }
            }
          : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))

      mountList({}, { 'page:view': true }, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageLangSelect).vm

        cy.get('.lang-select .v-field').click()
        cy.get('.v-overlay .v-list-item').should('have.length', 3)
        cy.get('.v-overlay .v-list-item').eq(0).should('contain', 'Up to date')
        cy.get('.v-overlay .v-list-item').eq(1).should('contain', 'Needs update: 3 · Missing: 1')
        cy.get('.v-overlay .v-list-item').eq(2).should('contain', 'AI draft: 2')
        cy.then(() => {
          // the selector loads all languages, the page counts only the current one
          const all = (call) => call.args[0].fetchPolicy === 'no-cache' && call.args[0].variables?.cached && !call.args[0].variables.langs
          expect(query.getCalls().filter(all)).to.have.length(1)
          expect(vm.states.de).to.deep.include({ stale: 3, missing: 1 })
        })
      })
    })

    it('does not fetch the translation states without page:view permission', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [] } })

      mountList({}, {}, { query }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageLangSelect).vm
        query.resetHistory()
        vm.fetchStates()
        expect(query).not.to.have.been.called
      })
    })

    it('reports failed translations', () => {
      const mutate = cy.stub().resolves({ data: { translatePage: { id: 'batch-1', total: 1 } } })
      const query = cy.stub().callsFake(({ variables }) => Promise.resolve(variables.batch
        ? { data: { translateProgress: { total: 1, done: 0, failed: 1 } } }
        : { data: { pages: { data: [], paginatorInfo: { currentPage: 1, lastPage: 1 } } } }
      ))

      mountList({}, { 'page:save': true, 'text:translate': true, 'page:view': true }, { query, mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const add = cy.spy(vm.messages, 'add')
        vm.$refs.tree.statsFlat = [variant('page-1', 'de'), variant('page-3', 'en')]
        const translating = vm.runAction('translate')
        close(['de'])

        return translating.then(() => {
          expect(mutate.firstCall.args[0].variables.id).to.deep.equal(['page-1', 'page-3'])
          expect(add).to.have.been.calledWithMatch(/1 translation failed/, 'error')
        })
      })
    })

    it('does not translate without text:translate permission', () => {
      const mutate = cy.stub()

      mountList({}, { 'page:save': true, 'page:view': true }, { mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        vm.$refs.tree.statsFlat = [variant('page-1', 'de')]

        close(false)

        return Promise.resolve(vm.runAction('translate')).then(() => {
          expect(modal.show).to.equal(false)
          expect(mutate).not.to.have.been.called
        })
      })
    })

    it('ignores the changes of the stale variants only', () => {
      const mutate = cy.stub().resolves({ data: { ignoreChanges: [{ id: 'page-1' }] } })

      mountList({}, { 'page:save': true, 'page:view': true }, { mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const stale = variant('page-1', 'de', 'en', { stale: true })
        vm.$refs.tree.statsFlat = [stale, variant('page-2', 'de'), variant('page-3', 'en', 'en', { stale: true })]

        return vm.runAction('ignore-changes').then(() => {
          expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['page-1'], lang: 'de' })
          expect(stale.data.stale).to.equal(false)
          expect(stale._checked).to.equal(false)
        })
      })
    })

    it('reports when only source variants are selected for deleting a language', () => {
      const mutate = cy.stub()

      mountList({}, { 'page:drop': true, 'page:view': true }, { mutate }, 'de').then(({ wrapper }) => {
        const vm = wrapper.findComponent(PageListItems).vm
        const add = cy.spy(vm.messages, 'add')
        vm.$refs.tree.statsFlat = [variant('page-1', 'de', 'de')]

        return Promise.resolve(vm.runAction('drop-lang')).then(() => {
          expect(mutate).not.to.have.been.called
          expect(add).to.have.been.calledWithMatch(/source language/, 'info')
        })
      })
    })
  })
})
