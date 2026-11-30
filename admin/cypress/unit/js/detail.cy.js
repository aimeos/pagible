import { isReactive, reactive } from 'vue'
import { detailBase } from '../../../js/detail'
import { CHANGED, on } from '../../../js/echo'
import { dialogs, dismiss } from '../../../js/modal'
import { latest } from '../../../js/utils'

describe('changes()', () => {
  afterEach(() => dismiss())

  it('opens the conflicts once, keeps them current and closes them', () => {
    const ctx = { changed: { editor: 'a' }, changesDialog: null, resolved: cy.stub() }

    detailBase.methods.changes.call(ctx)
    detailBase.methods.changes.call(ctx)

    const open = dialogs.filter((entry) => entry.show)
    const entry = open[0]
    const dialog = ctx.changesDialog

    expect(open).to.have.length(1)
    expect(entry.props.changed).to.equal(ctx.changed)

    ctx.changed = { editor: 'b', data: { name: { resolved: true, chosen: 'x' } } }
    expect(entry.props.changed.editor).to.equal('b')

    entry.props.onResolve({ section: 'data', key: 'name', value: 'x' })
    entry.props.onUnresolve({ section: 'data', key: 'name' })
    expect(ctx.resolved).to.have.been.calledOnceWith({ section: 'data', key: 'name', value: 'x' })
    expect(ctx.changed.data.name).to.deep.equal({})

    detailBase.methods.changes.call(ctx, false)
    expect(entry.show).to.be.false

    return dialog.then(() => {
      expect(ctx.changesDialog).to.be.null
    })
  })
})

describe('history()', () => {
  afterEach(() => dismiss())

  it('opens the history with the current state and forwards its actions', () => {
    const current = { data: { name: 'Test' } }
    const ctx = {
      item: { id: '1' },
      historyDialog: null,
      apply: cy.stub(),
      canWrite: cy.stub().returns(false),
      historyCurrent: cy.stub().returns(current),
      use: cy.stub(),
      versions: cy.stub().resolves([])
    }

    detailBase.methods.history.call(ctx)
    detailBase.methods.history.call(ctx)
    const entry = dialogs.at(-1)
    const dialog = ctx.historyDialog

    expect(dialogs.filter((item) => item.show)).to.have.length(1)

    expect(entry.show).to.be.true
    expect(entry.props.current).to.equal(current)
    expect(entry.props.readonly).to.be.true
    ctx.canWrite.returns(true)
    expect(entry.props.readonly).to.be.false

    entry.props.load()
    entry.props.onApply({ name: 'new' }, { id: 'v1' })
    expect(ctx.versions).to.have.been.calledOnceWith('1')
    expect(ctx.apply).to.have.been.calledOnceWith({ name: 'new' }, { id: 'v1' })
    expect(entry.show).to.be.false

    return dialog.then(() => {
      expect(ctx.historyDialog).to.be.null

      detailBase.methods.history.call(ctx)
      const next = dialogs.at(-1)

      next.props.onUse({ id: 'v1' }, true)
      expect(ctx.use).to.have.been.calledOnceWith({ id: 'v1' }, true)
      expect(next.show).to.be.false
    })
  })

  it('denies applying and using versions without the save permission', () => {
    const ctx = {
      item: { id: '1' },
      historyDialog: null,
      apply: cy.stub(),
      canWrite: cy.stub().returns(false),
      historyCurrent: cy.stub().returns({}),
      messages: { denied: cy.stub() },
      use: cy.stub(),
      versions: cy.stub().resolves([])
    }

    detailBase.methods.history.call(ctx)
    const entry = dialogs.at(-1)

    entry.props.onApply({ name: 'new' }, { id: 'v1' })
    entry.props.onUse({ id: 'v1' }, true)

    expect(ctx.apply).not.to.have.been.called
    expect(ctx.use).not.to.have.been.called
    expect(ctx.messages.denied).to.have.been.calledTwice
    expect(entry.show).to.be.true
  })
})

describe('publish()', () => {
  it('ignores calls while publishing', () => {
    const ctx = { publishing: true, canWrite: cy.stub().returns(true), save: cy.stub().resolves(true) }

    detailBase.methods.publish.call(ctx)

    expect(ctx.save).not.to.have.been.called
  })

  it('stays in the left view after publishing and closing', () => {
    const ctx = {
      type: 'page',
      item: { id: '1' },
      destroyed: false,
      publishing: false,
      hasChanged: false,
      hasConflict: false,
      stacked: false,
      $vuetify: { locale: { current: 'en' } },
      $gettext: (str) => str,
      $apollo: { mutate: cy.stub().callsFake(() => Promise.resolve().then(() => (ctx.destroyed = true))) },
      $router: { push: cy.stub() },
      canWrite: cy.stub().returns(true),
      messages: { add: cy.stub(), error: cy.stub() },
      notify: cy.stub(),
      save: cy.stub().resolves(true)
    }

    return detailBase.methods.publish.call(ctx, null, true).then(() => {
      expect(ctx.$apollo.mutate).to.have.been.calledOnce
      expect(ctx.$router.push).not.to.have.been.called
    })
  })

  it('notifies only the publish state and the variant language, not the edits made meanwhile', () => {
    const ctx = {
      type: 'page',
      item: { id: '1', name: 'Saved', published: false },
      variantLang: 'de',
      publishing: false,
      hasChanged: false,
      hasConflict: false,
      $vuetify: { locale: { current: 'en' } },
      $gettext: (str) => str,
      $apollo: { mutate: cy.stub().callsFake(() => Promise.resolve().then(() => (ctx.item.name = 'Unsaved'))) },
      canWrite: cy.stub().returns(true),
      messages: { add: cy.stub(), error: cy.stub() },
      notify: cy.stub(),
      save: cy.stub().resolves(true)
    }

    detailBase.methods.publish.call(ctx)

    cy.wrap(ctx.notify).should('have.been.calledOnceWith', { published: true, publish_at: null, lang: 'de' })
  })
})

describe('schedule()', () => {
  it('publishes nothing without a date', () => {
    const ctx = { publishAt: null, publishTime: '10:00', publish: cy.stub() }

    detailBase.methods.schedule.call(ctx)

    expect(ctx.publish).not.to.have.been.called
  })
})

describe('notify()', () => {
  it('emits a copy of the item and keeps the item reactive', () => {
    const state = reactive({ item: { id: '1', name: 'old' } })
    const events = []
    const off = on('page', (data, name) => events.push([data, name]))

    detailBase.methods.notify.call({ type: 'page', item: state.item })
    off()
    state.item.name = 'new'

    // nested objects are wrapped again on access, which marking them raw would prevent
    expect(isReactive(state.item)).to.be.true
    expect(events).to.have.length(1)
    expect(events[0][1]).to.equal(CHANGED)
    expect(events[0][0].name).to.equal('old')
  })

  it('emits only the passed fields with the item ID', () => {
    const events = []
    const off = on('page', (data, name) => events.push([data, name]))

    detailBase.methods.notify.call({ type: 'page', item: { id: '1', name: 'unsaved' } }, { lang: 'de', stale: false })
    off()

    expect(events).to.deep.equal([[{ id: '1', lang: 'de', stale: false }, CHANGED]])
  })

  it('does nothing without a saved item', () => {
    const fn = cy.stub()
    const off = on('page', fn)

    detailBase.methods.notify.call({ type: 'page', item: {} })
    off()

    expect(fn).not.to.have.been.called
  })
})

describe('reload()', () => {
  it('applies the latest response only and resolves superseded calls with its result', () => {
    const resolves = []
    const ctx = {
      type: 'page',
      item: { id: '1' },
      queries: {},
      loads: latest(),
      reloading: null,
      hasChanged: false,
      $apollo: { query: () => new Promise((resolve) => resolves.push(resolve)) },
      $gettext: (str) => str,
      messages: { add: cy.stub() },
      load: cy.stub(),
      reset: cy.stub(),
      variables: () => ({})
    }

    const first = detailBase.methods.reload.call(ctx)
    const second = detailBase.methods.reload.call(ctx)

    resolves[1]({ data: { page: { id: 'new', latest: { published: true } } } })
    resolves[0]({ data: { page: { id: 'old', latest: { published: false } } } })

    return Promise.all([first, second]).then((results) => {
      expect(results).to.deep.equal([true, true])
      expect(ctx.load).to.have.been.calledOnce
      expect(ctx.load.firstCall.args[0].id).to.equal('new')
      expect(ctx.item.published).to.equal(true)
      expect(ctx.messages.add).not.to.have.been.called
    })
  })
})

describe('reload() with edits', () => {
  it('stops loading and resolves null if the item was edited meanwhile', () => {
    const ctx = {
      type: 'page',
      item: { id: '1' },
      queries: {},
      loads: latest(),
      loading: true,
      reloading: null,
      hasChanged: true,
      $apollo: { query: () => Promise.resolve({ data: { page: { id: '1', latest: { published: true } } } }) },
      $gettext: (str) => str,
      messages: { error: cy.stub() },
      load: cy.stub(),
      reset: cy.stub(),
      variables: () => ({})
    }

    return detailBase.methods.reload.call(ctx).then((ok) => {
      expect(ok).to.equal(null)
      expect(ctx.loading).to.equal(false)
      expect(ctx.load).not.to.have.been.called
    })
  })
})

describe('saved()', () => {
  it('applies the saved version and lets the lists reload by notify()', () => {
    const ctx = { item: { id: '1', published: true }, notify: cy.stub() }

    detailBase.methods.saved.call(ctx, { published: false, editor: 'me', created_at: '2026-01-01 00:00:00' })

    expect(ctx.item).to.include({ published: false, editor: 'me', updated_at: '2026-01-01 00:00:00' })
    expect(ctx.notify).to.have.been.calledOnceWith(null)
  })

  it('notifies the sent values and the version state if the item was edited while saving', () => {
    const sent = { id: '1', name: 'Renamed', path: 'renamed', published: true }
    const ctx = { item: { id: '1', name: 'Unsaved', path: 'unsaved', published: true }, hasChanged: true, notify: cy.stub() }

    detailBase.methods.saved.call(ctx, { published: false, editor: 'me', created_at: '2026-01-01 00:00:00' }, sent)

    expect(ctx.notify).to.have.been.calledOnceWith({
      id: '1',
      name: 'Renamed',
      path: 'renamed',
      published: false,
      publish_at: null,
      editor: 'me',
      updated_at: '2026-01-01 00:00:00'
    })
  })

  it('notifies only the version state if the item was edited while saving and nothing was sent', () => {
    const ctx = { item: { id: '1', name: 'Unsaved' }, hasChanged: true, notify: cy.stub() }

    detailBase.methods.saved.call(ctx, { published: true, editor: 'me', created_at: '2026-01-01 00:00:00' })

    expect(ctx.notify).to.have.been.calledOnceWith({
      published: true,
      publish_at: null,
      editor: 'me',
      updated_at: '2026-01-01 00:00:00'
    })
  })
})

describe('save()', () => {
  it('saves the item by saveOnce() unless saving is blocked', () => {
    const ctx = {
      saveBlocked: cy.stub().returns(false),
      saveItem: cy.stub().resolves(true),
      saveOnce: cy.spy((fcn, quiet) => fcn(quiet)),
    }

    return detailBase.methods.save.call(ctx, true).then((result) => {
      expect(result).to.equal(true)
      expect(ctx.saveItem).to.have.been.calledOnceWith(true)

      ctx.saveBlocked.returns(true)
      return detailBase.methods.save.call(ctx)
    }).then((result) => {
      expect(result).to.equal(false)
      expect(ctx.saveOnce).to.have.been.calledOnce
      expect(detailBase.methods.saveBlocked()).to.equal(false)
    })
  })
})
