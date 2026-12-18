import { print } from 'graphql'
import { applicable, flatList, listCore, listQuery, listTexts, mutateList, trashMessage, useList } from '../../../js/lists'
import { has, run } from '../../../js/shortcuts'
import { useUserStore } from '../../../js/stores'
import { listFetchPolicy, mutation } from '../../../js/graphql'
import { close, modal } from '../../../js/modal'
import EditBulkDialog from '../../../js/components/EditBulkDialog.vue'
import { latest } from '../../../js/utils'

const methods = { ...listCore.methods, ...flatList.methods }

function list(props = {}) {
  const vm = {
    type: 'file',
    items: [],
    checked: new Set(),
    loading: false,
    outdated: true,
    last: 1,
    loads: latest(),
    user: { can: () => true },
    messages: { add: cy.stub(), error: cy.stub(), denied: cy.stub() },
    $gettext: (msg) => msg,
    $ngettext: (one, many, num) => (num === 1 ? one : many),
    failed: (action) => `Error ${action}`,
    hydrate: (entry) => entry,
    options: () => ({}),
    ...props
  }

  for (const name of ['allowed', 'entry', 'keyAction', 'refresh', 'reload', 'runAction', 'search', 'targets', 'track', 'selected', 'drop', 'keep', 'mutate', 'invalidate']) {
    vm[name] ??= methods[name].bind(vm)
  }

  return vm
}

// runs the callback with realtime updates enabled
function realtime(fn) {
  const root = document.querySelector('[data-cy-root]')

  root.id = 'app'
  root.dataset.reverb = '{}'

  try {
    fn()
  } finally {
    delete root.dataset.reverb
  }
}

describe('useList()', () => {
  it('checks the permission of the create shortcut when it is used', () => {
    const create = cy.stub()

    cy.mount({ props: { embed: Boolean }, setup: () => useList('page', null, create), render: () => null }).then(() => {
      const user = useUserStore()

      user.me = { permission: {} }
      expect(has('create')).to.equal(false)
      expect(run('create')).to.equal(false)

      user.me = { permission: { 'page:add': true } }
      expect(has('create')).to.equal(true)
      expect(run('create')).to.equal(true)
      expect(create).to.have.been.calledOnce
      user.me = null
    })
  })
})

describe('mutation()', () => {
  it('adds the variables for the language and the publish date', () => {
    const doc = print(mutation('pub', 'page', true, true))

    expect(doc).to.include('$at: DateTime')
    expect(doc).to.include('$lang: String')
    expect(doc).to.include('pubPage(id: $id, at: $at, lang: $lang)')
  })

  it('requires the language for the variant mutations', () => {
    const doc = print(mutation('drop', 'pageVariant', true))

    expect(doc).to.include('$lang: String!')
    expect(doc).to.include('dropPageVariant(id: $id, lang: $lang)')
  })

  it('caches the documents per variant', () => {
    expect(mutation('pub', 'file', false, true)).to.equal(mutation('pub', 'file', false, true))
    expect(mutation('pub', 'file', false, true)).not.to.equal(mutation('pub', 'file'))
  })
})

describe('listQuery()', () => {
  it('builds the paginated list query of the type', () => {
    const doc = print(listQuery('element', 'id name'))

    expect(doc).to.include('$filter: ElementFilter')
    expect(doc).to.include('$sort: [QueryElementsSortOrderByClause!]')
    expect(doc).to.include('elements(')
    expect(doc).to.include('lastPage')
    expect(doc).to.match(/data \{\s+id\s+name\s+\}/)
  })

  it('adds the extra variables, arguments and paginator fields', () => {
    const doc = print(listQuery('page', 'id', '', '$lang: String', 'lang: $lang', 'currentPage lastPage'))

    expect(doc).to.include('$lang: String')
    expect(doc).to.match(/publish: \$publish\s+lang: \$lang\s+\)/)
    expect(doc).to.match(/paginatorInfo \{\s+currentPage\s+lastPage\s+\}/)
  })
})

describe('listTexts()', () => {
  it('returns the error messages of the list actions per type', () => {
    expect(listTexts('page').drop).to.equal('Error trashing page')
    expect(listTexts('element').search).to.equal('Error fetching shared elements')
    expect(listTexts('file').pub).to.equal('Error publishing file')
    expect(Object.keys(listTexts('file'))).to.deep.equal(['drop', 'keep', 'pub', 'purge', 'save', 'search'])
  })

  it('is used by failed() of the lists', () => {
    expect(listCore.methods.failed.call({ type: 'element' }, 'purge')).to.equal('Error purging shared element')
  })
})

describe('queryOptions()', () => {
  it('builds the list query variables without the empty filter values and the own variables', () => {
    const vm = {
      query: 'QUERY',
      filter: { view: 'tree', trashed: 'ONLY', publish: 'DRAFT', status: 1, editor: null, lang: 'de' },
      queryVars: () => ({ lang: 'en' })
    }

    const options = listCore.methods.queryOptions.call(vm, { any: 'term' }, 2, 50, [{ column: 'ID' }])

    expect(options.query).to.equal('QUERY')
    expect(options.variables).to.deep.equal({
      filter: { status: 1, any: 'term' },
      sort: [{ column: 'ID' }],
      page: 2,
      limit: 50,
      trashed: 'ONLY',
      publish: 'DRAFT',
      lang: 'en'
    })
  })

  it('uses the passed trashed filter and the defaults', () => {
    const vm = { filter: { lang: 'de' }, queryVars: () => ({}) }
    const options = listCore.methods.queryOptions.call(vm, {}, 1, 10, null, 'WITH')

    expect(options.variables.filter).to.deep.equal({ lang: 'de' })
    expect(options.variables.trashed).to.equal('WITH')
    expect(options.variables.publish).to.equal(null)
  })

  it('does not cache the results of search terms', () => {
    const vm = { filter: {}, queryVars: () => ({}) }

    realtime(() => {
      expect(listCore.methods.queryOptions.call(vm, { any: 'term' }, 1, 10, null).fetchPolicy).to.equal('no-cache')
      expect(listCore.methods.queryOptions.call(vm, {}, 1, 10, null).fetchPolicy).to.equal(listFetchPolicy())
      expect(listFetchPolicy()).to.equal('cache-first')
    })
  })

  it('treats uncached search results as expired', () => {
    const diff = cy.stub().returns({ complete: true })
    const vm = {
      filter: {},
      term: '',
      queryVars: () => ({}),
      $apollo: { cache: { diff } }
    }

    vm.options = () => flatList.methods.options.call(vm)
    vm.queryOptions = listCore.methods.queryOptions.bind(vm)

    realtime(() => {
      expect(flatList.methods.expired.call(vm)).to.equal(false)
      vm.term = 'term'
      expect(flatList.methods.expired.call(vm)).to.equal(true)
      expect(diff).to.have.been.calledOnce
    })
  })
})

describe('mutateList()', () => {
  it('runs done() and resolves true on success', () => {
    const done = cy.stub()
    const vm = { $apollo: { mutate: cy.stub().resolves({}) }, messages: { error: cy.stub() } }

    return mutateList(vm, 'drop', 'pageVariant', ['1'], 'Error', ['1'], done, 'de').then((ok) => {
      expect(ok).to.be.true
      expect(done).to.have.been.calledOnce
      expect(vm.$apollo.mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1'], lang: 'de' })
    })
  })

  it('shows the error message and resolves false on failure', () => {
    const done = cy.stub()
    const vm = { $apollo: { mutate: cy.stub().rejects(new Error('failed')) }, messages: { error: cy.stub() } }

    return mutateList(vm, 'drop', 'file', ['1'], 'Error', ['ctx'], done).then((ok) => {
      expect(ok).to.be.false
      expect(done).not.to.have.been.called
      expect(vm.$apollo.mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1'] })
      expect(vm.messages.error).to.have.been.calledWith('Error', Cypress.sinon.match.instanceOf(Error), ['ctx'])
    })
  })
})

describe('applicable()', () => {
  const actions = [
    { key: 'publish', group: 'publish', label: 'Publish', applies: (item) => !item.published },
    { key: 'cut', group: 'clip', label: 'Cut', bulk: false, applies: () => true },
    { key: 'drop', group: 'trash', label: 'Delete', applies: (item) => !item.deleted_at },
    { key: 'keep', group: 'trash', label: 'Restore', applies: (item) => !!item.deleted_at }
  ]

  it('returns the actions applying to the item without counts', () => {
    const list = applicable(actions, { published: false })

    expect(list.map((action) => action.key)).to.deep.equal(['publish', 'cut', 'drop'])
    expect(list.map((action) => action.text)).to.deep.equal(['Publish', 'Cut', 'Delete'])
    expect(list.map((action) => action.divider)).to.deep.equal([false, true, true])
  })

  it('counts the selected items and skips the single item actions', () => {
    const list = applicable(actions, null, [{ published: true }, { published: false, deleted_at: 'x' }, {}])

    expect(list.map((action) => action.text)).to.deep.equal(['Publish (2)', 'Delete (2)', 'Restore (1)'])
    expect(list.map((action) => action.divider)).to.deep.equal([false, true, false])
  })

  it('uses the badge of the action instead of the count', () => {
    const list = applicable([{ ...actions[0], badge: () => '1/3' }], null, [{}])

    expect(list[0].text).to.equal('Publish (1/3)')
  })

  it('supports hidden, always shown and uncounted actions applying to all items by default', () => {
    const list = applicable([
      { key: 'edit', group: 'edit', label: 'Edit', counted: false },
      { key: 'hidden', group: 'edit', label: 'Hidden', hide: true },
      { key: 'paste', group: 'clip', label: 'Paste', always: true, badge: (item) => (item ? null : 3) }
    ], null, [])

    expect(list.map((action) => action.text)).to.deep.equal(['Paste (3)'])
    expect(applicable([{ key: 'edit', label: 'Edit', counted: false }], null, [{}, {}])[0].text).to.equal('Edit')
  })
})

describe('trashMessage()', () => {
  it('adds the undo action only if passed', () => {
    const vm = list()
    const undo = () => {}

    trashMessage(vm, 2, undo)
    trashMessage(vm, 1)

    expect(vm.messages.add.firstCall.args[0]).to.equal('%{num} entries moved to trash')
    expect(vm.messages.add.firstCall.args[3]).to.deep.equal({ label: 'Undo', handler: undo })
    expect(vm.messages.add.secondCall.args[3]).to.be.null
  })
})

describe('flatList', () => {
  it('returns the scheduled date as title', () => {
    const vm = list({ $gettext: (msg, args) => msg.replace('%{date}', args?.date), $vuetify: { locale: { current: 'en' } } })

    expect(methods.title.call(vm, {})).to.equal('')
    expect(methods.title.call(vm, { publish_at: '2026-01-02 10:00:00' })).to.match(/^Scheduled for .*2026/)
  })

  it('stops loading after the search succeeded', () => {
    const vm = list({
      $apollo: { query: cy.stub().resolves({ data: { files: { data: [{ id: '1' }], paginatorInfo: { lastPage: 2 } } } }) }
    })

    return vm.search().then((items) => {
      expect(items).to.deep.equal([{ id: '1' }])
      expect(vm.last).to.equal(2)
      expect(vm.loading).to.be.false
    })
  })

  it('stops loading after the search failed', () => {
    const vm = list({ $apollo: { query: cy.stub().rejects(new Error('offline')) } })

    return vm.search().then(() => {
      expect(vm.loading).to.be.false
      expect(vm.messages.error).to.have.been.calledWith('Error search')
    })
  })

  it('stops loading without searching or a message if the user can not view the items', () => {
    const query = cy.stub()
    const vm = list({ loading: true, user: { can: () => false }, $apollo: { query } })

    return vm.search().then((items) => {
      expect(items).to.deep.equal([])
      expect(vm.loading).to.be.false
      expect(query).not.to.have.been.called
      expect(vm.messages.denied).not.to.have.been.called
    })
  })

  it('goes back to the last page if the current page has no items any more', () => {
    const vm = list({
      page: 3,
      $apollo: { query: cy.stub().resolves({ data: { files: { data: [], paginatorInfo: { lastPage: 2 } } } }) }
    })

    return vm.search().then(() => {
      expect(vm.last).to.equal(2)
      expect(vm.page).to.equal(2)
    })
  })

  it('keeps the selected items still shown when revalidating', () => {
    const vm = list({
      checked: new Set(['1', '2']),
      $apollo: { query: cy.stub().resolves({ data: { files: { data: [{ id: '1' }, { id: '3' }] } } }) }
    })

    return methods.revalidate.call(vm).then(() => {
      expect([...vm.checked]).to.deep.equal(['1'])
      return vm.search()
    }).then(() => {
      expect(vm.checked.size).to.equal(0)
    })
  })

  it('drops only the cached list on reload', () => {
    const cache = { evict: cy.stub(), gc: cy.stub() }
    const clearStore = cy.stub()
    const vm = list({
      $apollo: {
        cache, clearStore,
        query: cy.stub().resolves({ data: { files: { data: [{ id: '1' }] } } })
      }
    })

    return vm.reload().then((items) => {
      expect(cache.evict).to.have.been.calledWith({ id: 'ROOT_QUERY', fieldName: 'files' })
      expect(clearStore).not.to.have.been.called
      expect(items).to.deep.equal([{ id: '1' }])
      expect(vm.loading).to.be.false
    })
  })

  it('applies only the latest search response', () => {
    let resolveFirst
    const query = cy.stub()
    query.onFirstCall().returns(new Promise((resolve) => (resolveFirst = resolve)))
    query.onSecondCall().resolves({ data: { files: { data: [{ id: 'new' }] } } })
    const vm = list({ $apollo: { query } })

    const first = cy.stub()
    vm.search().then(first)

    return vm.search().then(() => {
      expect(vm.loading).to.be.false
      vm.loading = true // still set while the old response arrives
      resolveFirst({ data: { files: { data: [{ id: 'old' }] } } })
      return new Promise((resolve) => setTimeout(resolve))
    }).then(() => {
      expect(first).not.to.have.been.called
      expect(vm.items).to.deep.equal([{ id: 'new' }])
      expect(vm.loading).to.be.true
    })
  })

  it('goes back to the first page when the search changes', () => {
    const vm = list({ page: 3, debouncedSearch: Object.assign(cy.stub(), { cancel: cy.stub() }), search: cy.stub() })
    const research = methods.research.bind(vm)

    research(true)
    expect(vm.page).to.equal(1)
    expect(vm.search).not.to.have.been.called
    expect(vm.debouncedSearch).not.to.have.been.called

    research(true)
    expect(vm.debouncedSearch).to.have.been.calledOnce

    research()
    expect(vm.search).to.have.been.calledOnce
  })

  it('checks all items if one is unchecked, otherwise unchecks all', () => {
    const vm = list({ items: [{ id: '1' }, { id: '2' }], checked: new Set(['1']) })
    Object.defineProperty(vm, 'allChecked', { get: () => flatList.computed.allChecked.call(vm) })

    expect(vm.allChecked).to.be.false

    methods.toggle.call(vm)
    expect([...vm.checked]).to.deep.equal(['1', '2'])
    expect(vm.allChecked).to.be.true

    methods.toggle.call(vm)
    expect(vm.checked.size).to.equal(0)
    expect(vm.allChecked).to.be.false
  })

  it('keeps only the selected items still shown after changing the language of a single item', () => {
    const vm = list({
      checked: new Set(['1', '2']),
      $apollo: { mutate: cy.stub().resolves({}) },
      invalidate: cy.stub()
    })
    vm.search = cy.stub().callsFake(() => {
      vm.items = [{ id: '3' }, { id: '2' }]
      vm.checked = new Set()
      return Promise.resolve(vm.items)
    })

    return methods.save.call(vm, { lang: 'de' }, ['3']).then(() => {
      expect([...vm.checked]).to.deep.equal(['2'])
    })
  })

  it('unchecks all items after changing the language of the selected items', () => {
    const vm = list({
      checked: new Set(['1', '2']),
      $apollo: { mutate: cy.stub().resolves({}) },
      invalidate: cy.stub(),
      search: cy.stub().resolves([])
    })

    return methods.save.call(vm, { lang: 'de' }, ['1', '2'], true).then(() => {
      expect(vm.$apollo.mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1', '2'], input: { lang: 'de' } })
      expect(vm.checked.size).to.equal(0)
    })
  })

  it('denies changing the language without permission', () => {
    const can = cy.stub().returns(false)
    const vm = list({ user: { can }, $apollo: { mutate: cy.stub() } })

    methods.save.call(vm, { lang: 'de' }, ['1'])

    expect(can).to.have.been.calledOnceWith('file:save')
    expect(vm.messages.denied).to.have.been.calledOnce
    expect(vm.$apollo.mutate).not.to.have.been.called
  })

  it('asks for the language and saves it for the items', () => {
    const vm = list({ save: cy.stub().resolves() })
    const editing = methods.edit.call(vm, [{ id: '1' }, { id: '2' }])

    expect(modal.component).to.equal(EditBulkDialog)
    expect(modal.props).to.deep.equal({ count: 2, type: 'file' })
    close({ lang: 'de' })

    return editing.then(() => {
      expect(vm.save).to.have.been.calledOnceWith({ lang: 'de' }, ['1', '2'], true)
    })
  })

  it('saves the tag of the items', () => {
    const vm = list({ save: cy.stub().resolves() })
    const editing = methods.edit.call(vm, [{ id: '1' }])

    expect(modal.props).to.deep.equal({ count: 1, type: 'file' })
    close({ tag: 'deck-1' })

    return editing.then(() => {
      expect(vm.save).to.have.been.calledOnceWith({ tag: 'deck-1' }, ['1'], true)
    })
  })

  it('denies editing without opening the language dialog if the user can not save the items', () => {
    const can = cy.stub().returns(false)
    const vm = list({ user: { can }, save: cy.stub() })

    return methods.edit.call(vm, [{ id: '1' }]).then(() => {
      expect(can).to.have.been.calledOnceWith('file:save')
      expect(vm.messages.denied).to.have.been.calledOnce
      expect(modal.component).not.to.equal(EditBulkDialog)
      expect(vm.save).not.to.have.been.called
    })
  })

  it('saves nothing if the language dialog is dismissed', () => {
    const vm = list({ save: cy.stub() })
    const editing = methods.edit.call(vm, [{ id: '1' }], { id: '1' })

    close(false)

    return editing.then(() => {
      expect(vm.save).not.to.have.been.called
    })
  })

  it('shows the trash message with undo after dropping', () => {
    const item = { id: '1' }
    const vm = list({ mutate: cy.stub().resolves(true), keep: cy.stub() })

    vm.drop([item])

    cy.wrap(vm.messages.add).should('have.been.calledOnce').then(() => {
      const action = vm.messages.add.firstCall.args[3]
      expect(vm.messages.add.firstCall.args[0]).to.equal('Moved to trash')
      action.handler()
      expect(vm.keep).to.have.been.calledWith([item])
    })
  })

  it('shows the trash message without undo if restoring is not allowed', () => {
    const vm = list({ mutate: cy.stub().resolves(true), user: { can: (perm) => perm !== 'file:keep' } })

    vm.drop([{ id: '1' }])

    cy.wrap(vm.messages.add).should('have.been.calledOnce').then(() => {
      expect(vm.messages.add.firstCall.args[3]).to.be.null
    })
  })
})

describe('runAction()', () => {
  function table(vm, props = {}) {
    vm.actionTable = [
      { key: 'drop', command: 'drop', allow: true, applies: (item) => !item.deleted_at, run: cy.stub().returns('done'), ...props },
      { key: 'keep', allow: false, applies: () => true, run: cy.stub() }
    ]
    return vm
  }

  it('runs the action with the passed item and the item itself', () => {
    const vm = table(list())
    const item = { id: '1' }

    expect(vm.runAction('drop', item)).to.equal('done')
    expect(vm.actionTable[0].run).to.have.been.calledOnceWith([item], item)
  })

  it('runs the action with the selected items it applies to', () => {
    const vm = table(list({ items: [{ id: '1' }, { id: '2', deleted_at: 'now' }, { id: '3' }], checked: new Set(['1', '2']) }))

    vm.runAction('drop')

    expect(vm.actionTable[0].run).to.have.been.calledOnceWith([{ id: '1' }], null)
  })

  it('runs actions without applies() for all selected items', () => {
    const vm = table(list({ items: [{ id: '1' }, { id: '2', deleted_at: 'now' }], checked: new Set(['1', '2']) }), { applies: undefined })

    vm.runAction('drop')

    expect(vm.actionTable[0].run).to.have.been.calledOnceWith([{ id: '1' }, { id: '2', deleted_at: 'now' }], null)
  })

  it('denies actions the user is not allowed to run', () => {
    const vm = table(list())

    vm.runAction('keep', { id: '1' })
    vm.runAction('unknown', { id: '1' })

    expect(vm.actionTable[1].run).not.to.have.been.called
    expect(vm.messages.denied).to.have.been.calledTwice
  })

  it('shows the message of the action once if it applies to no item', () => {
    const vm = table(list({ items: [{ id: '1', deleted_at: 'now' }, { id: '2', deleted_at: 'now' }], checked: new Set(['1', '2']) }), {
      empty: (items) => (items.length === 2 ? 'Nothing to do' : null)
    })

    vm.runAction('drop')

    expect(vm.actionTable[0].run).not.to.have.been.called
    expect(vm.messages.add).to.have.been.calledOnceWith('Nothing to do', 'info')
  })

  it('toggles the selection of the item by the shortcut', () => {
    const vm = table(list({ toggleCheck: cy.stub() }))

    const ev = new KeyboardEvent('keydown', { key: ' ', cancelable: true })

    vm.embed = true
    vm.keyAction(ev, { id: '1' }, 'list')

    expect(ev.defaultPrevented).to.be.true
    expect(vm.toggleCheck).to.have.been.calledOnceWith({ id: '1' })
    expect(vm.actionTable[0].run).not.to.have.been.called
  })
})
