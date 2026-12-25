import { CHANGED, RECONNECT, emit, on, resync } from '../../../js/echo'
import { bulkPatch, eventPatch, listEcho, setupReload } from '../../../js/livesync'

describe('eventPatch()', () => {
  it('maps a list event to the row update fields', () => {
    const event = {
      data: { name: 'Home' },
      id: 'p1',
      published: true,
      deleted_at: null,
      publish_at: null,
      updated_at: '2026-06-18',
      editor: 'a@b',
      latest_id: 'v9',
    }

    expect(eventPatch(event)).to.deep.equal({
      name: 'Home',
      id: 'p1',
      published: true,
      deleted_at: null,
      publish_at: null,
      updated_at: '2026-06-18',
      editor: 'a@b',
      latest_id: 'v9',
    })
  })
})

describe('bulkPatch()', () => {
  it('maps one id of a bulk event to its row update fields', () => {
    // data is pre-sanitized by the caller (sanitized once for the whole batch)
    const data = { lang: 'de', published: false }
    const event = { editor: 'a@b', latest: { p1: 'v1', p2: 'v2' } }

    expect(bulkPatch(data, event, 'p2')).to.deep.equal({
      lang: 'de',
      published: false,
      id: 'p2',
      editor: 'a@b',
      latest_id: 'v2',
    })
  })

  it('takes the variant language of the id from the event', () => {
    const event = { editor: 'a@b', latest: { p1: 'v1' }, langs: { p1: 'de' } }

    expect(bulkPatch({ published: true }, event, 'p1')).to.deep.equal({
      published: true,
      lang: 'de',
      id: 'p1',
      editor: 'a@b',
      latest_id: 'v1',
    })
  })
})

describe('listEcho()', () => {
  function vm() {
    return {
      outdated: false,
      patched: [],
      patchItems(items) { this.patched.push(...items) },
      reloads: () => true
    }
  }

  it('flags the list outdated on reconnect', () => {
    const m = vm()
    listEcho(m, null, RECONNECT)
    expect(m.outdated).to.be.true
  })

  it('flags the list outdated on a structural change', () => {
    const m = vm()
    listEcho(m, {}, 'added')
    expect(m.outdated).to.be.true
  })

  it('patches the row on a patch action', () => {
    const m = vm()
    listEcho(m, { id: 'p1', data: {} }, 'saved')
    expect(m.outdated).to.be.false
    expect(m.patched[0].id).to.equal('p1')
  })

  it('patches every listed row of an event with several ids', () => {
    const m = vm()
    listEcho(m, { ids: ['p1', 'p2'], data: { lang: 'de' }, latest: { p1: 'v1', p2: 'v2' } }, 'saved')
    expect(m.outdated).to.be.false
    expect(m.patched.map((p) => p.id)).to.deep.equal(['p1', 'p2'])
    expect(m.patched[1].lang).to.equal('de')
    expect(m.patched[1].latest_id).to.equal('v2')
  })

  it('flags the list outdated if several items were saved with different values', () => {
    const event = { ids: ['p1', 'p2'], data: { published: false, updated_at: '2026-06-18' }, latest: { p1: 'v1', p2: 'v2' }, editor: 'a@b' }
    const m = { ...vm(), items: [{ id: 'p2' }] }
    listEcho(m, event, 'saved')
    expect(m.outdated).to.be.true
    // the state of the rows is known nevertheless
    expect(m.patched[1]).to.deep.equal({ id: 'p2', published: false, updated_at: '2026-06-18', editor: 'a@b', latest_id: 'v2' })

    const tree = { ...vm(), nodes: (ids) => ids.filter((id) => id === 'p1') }
    listEcho(tree, event, 'saved')
    expect(tree.outdated).to.be.true
  })

  it('keeps the list if none of the items saved with different values are listed', () => {
    const event = { ids: ['p1', 'p2'], data: { published: false } }

    for (const m of [{ ...vm(), items: [{ id: 'p3' }] }, { ...vm(), nodes: () => [] }]) {
      listEcho(m, event, 'saved')
      expect(m.outdated).to.be.false
    }
  })

  it('reloads the list for purged events with several ids', () => {
    const m = vm()
    listEcho(m, { ids: ['p1', 'p2'] }, 'purged')
    expect(m.outdated).to.be.true
    expect(m.patched).to.be.empty
  })

  it('patches the row with the item saved in this tab and marks the list as edited', () => {
    const m = vm()
    listEcho(m, { id: 'p1', name: 'Home' }, CHANGED)
    expect(m.outdated).to.be.false
    expect(m.edited).to.be.true
    expect(m.patched).to.deep.equal([{ id: 'p1', name: 'Home' }])
  })

  it('keeps the patch only if the list trusts it', () => {
    const m = { ...vm(), edited: false, reloads: () => false }
    listEcho(m, { id: 'p1', name: 'Home' }, CHANGED)
    expect(m.edited).to.be.false
    expect(m.patched).to.deep.equal([{ id: 'p1', name: 'Home' }])
  })

  it('lets a list view refetch its rows after translations', () => {
    const m = { outdated: false, refetchIds: cy.stub(), patchItems: cy.stub() }

    listEcho(m, { ids: ['p1', 'p2'], langs: ['de'] }, 'translated')
    listEcho({ ...m, refetchIds: undefined }, { ids: ['p1'] }, 'translated')

    expect(m.refetchIds).to.have.been.calledOnceWith(['p1', 'p2'])
    expect(m.patchItems).to.have.been.calledOnce
  })

  it('drives a list view to a reload on reconnect via listEcho', () => {
    const m = { outdated: false, patchItems() {} }
    const off = on('page', (event, name) => listEcho(m, event, name))

    resync(['page'])
    off()

    expect(m.outdated).to.be.true
  })
})

describe('setupReload()', () => {
  it('reloads a detail view debounced and cancels it on dispose', () => {
    const wait = () => new Promise((done) => setTimeout(done, 400))
    const reload = cy.stub()
    const dispose = setupReload('page', 'page-1', reload, () => true)

    emit('page', 'saved', { id: 'other' })
    emit('page', CHANGED, { id: 'page-1' })
    emit('page', 'saved', { id: 'page-1' })
    emit('page', 'translated', { ids: ['page-1'] })

    return wait().then(() => {
      expect(reload).to.have.been.calledOnce

      emit('page', RECONNECT)
      dispose()
      return wait()
    }).then(() => {
      expect(reload).to.have.been.calledOnce
    })
  })

  it('reloads after translations only into the language of the detail view', () => {
    const wait = () => new Promise((done) => setTimeout(done, 400))
    const reload = cy.stub()
    const dispose = setupReload('page', 'page-1', reload, () => true, () => 'de')

    emit('page', 'translated', { ids: ['page-1'], langs: ['fr'] })
    emit('page', 'translated', { ids: ['page-1'], langs: { 'page-1': 'fr' } })

    return wait().then(() => {
      expect(reload).not.to.have.been.called

      emit('page', 'translated', { ids: ['page-1'], langs: { 'page-1': 'de' } })
      return wait()
    }).then(() => {
      expect(reload).to.have.been.calledOnce

      emit('page', 'translated', { ids: ['page-1'], langs: ['fr', 'de'] })
      return wait()
    }).then(() => {
      dispose()
      expect(reload).to.have.been.calledTwice
    })
  })

  it('does not reload when disabled', () => {
    const reload = cy.stub()
    const dispose = setupReload('page', 'page-1', reload, () => false)

    emit('page', 'saved', { id: 'page-1' })

    return new Promise((done) => setTimeout(done, 400)).then(() => {
      dispose()
      expect(reload).not.to.have.been.called
    })
  })
})
