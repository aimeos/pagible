import {
  backoff,
  bindReconnect,
  channelName,
  connect,
  disconnect,
  emit,
  on,
  realtime,
  resubscribe,
  resync,
  CHANGED,
  PATCH_ACTIONS,
  LIST_ACTIONS,
  RECONNECT,
} from '../../../js/echo'

describe('backoff()', () => {
  it('retries loading the Echo libraries with increasing delays', () => {
    expect(backoff(0)).to.equal(0)
    expect(backoff(1)).to.equal(30000)
    expect(backoff(2)).to.equal(60000)
    expect(backoff(3)).to.equal(120000)
    expect(backoff(10)).to.equal(600000)
  })
})

describe('bindReconnect()', () => {
  function connection() {
    let connected
    const echo = {
      connector: {
        pusher: {
          connection: {
            bind(name, callback) {
              expect(name).to.equal('connected')
              connected = callback
            }
          }
        }
      }
    }

    return { echo, fire: () => connected() }
  }

  it('treats the first connection of each Echo instance as initial', () => {
    const reconnect = cy.stub()
    const first = connection()
    const second = connection()

    bindReconnect(first.echo, reconnect)
    bindReconnect(second.echo, reconnect)

    first.fire()
    second.fire()
    expect(reconnect).not.to.have.been.called

    first.fire()
    expect(reconnect).to.have.been.calledOnce

    second.fire()
    expect(reconnect).to.have.been.calledTwice
  })
})

describe('realtime()', () => {
  beforeEach(() => {
    document.querySelector('[data-cy-root]').id = 'app'
  })

  afterEach(() => {
    document.querySelector('#app')?.removeAttribute('data-reverb')
  })

  it('is disabled without Reverb configuration', () => {
    expect(realtime()).to.equal(false)
  })

  it('is enabled with Reverb configuration', () => {
    document.querySelector('#app').dataset.reverb = '{"key":"test"}'
    expect(realtime()).to.equal(true)
  })
})

describe('connect()', () => {
  beforeEach(() => {
    document.querySelector('[data-cy-root]').id = 'app'
    document.querySelector('#app').dataset.reverb = '{"key":"test","host":"127.0.0.1","port":1,"scheme":"http"}'
  })

  afterEach(() => {
    document.querySelector('#app')?.removeAttribute('data-reverb')
    return disconnect()
  })

  it('does not join channels on a connection closed while the libraries were loading', () => {
    const pending = connect(['page'])
    const fn = cy.stub()
    const off = on('page', fn)

    return disconnect().then(() => pending).then(() => {
      resync()
      off()
      expect(fn).not.to.have.been.called
    })
  })

  it('emits a reconnect for the joined types only', () => {
    const page = cy.stub()
    const file = cy.stub()
    const offs = [on('page', page), on('file', file)]

    return connect(['page']).then(() => {
      resync()
      offs.forEach((off) => off())

      expect(page).to.have.been.calledOnceWith(null, RECONNECT)
      expect(file).not.to.have.been.called
    })
  })
})

describe('channelName()', () => {
  it('targets the per-type channel scoped to the tenant', () => {
    expect(channelName('page', 'acme')).to.equal('cms.acme.page')
  })

  it('omits the tenant segment when there is no tenant', () => {
    expect(channelName('element', '')).to.equal('cms.element')
  })
})

describe('action vocabularies', () => {
  it('patch actions are the in-place row updates', () => {
    expect(PATCH_ACTIONS).to.deep.equal(['saved', 'published', 'restored', 'dropped'])
  })

  it('list actions extend patch actions with the structural and variant ones', () => {
    expect(LIST_ACTIONS).to.deep.equal([
      'saved', 'published', 'restored', 'dropped', 'added', 'moved', 'purged', 'translated', 'source', 'ignored',
    ])
  })

  it('the reconnect sentinel is not a real action', () => {
    expect(PATCH_ACTIONS).to.not.include(RECONNECT)
    expect(LIST_ACTIONS).to.not.include(RECONNECT)
  })
})

describe('on() and emit()', () => {
  it('calls the listeners of the type until they are removed', () => {
    const page = cy.stub()
    const file = cy.stub()
    const off = on('page', page)
    const offFile = on('file', file)

    emit('page', 'saved', { id: 'p1' })
    off()
    emit('page', 'saved', { id: 'p2' })
    offFile()

    expect(page).to.have.been.calledOnceWith({ id: 'p1' }, 'saved')
    expect(file).not.to.have.been.called
  })

  it('keeps notifying listeners when one throws', () => {
    const warning = cy.stub(console, 'warn')
    const fn = cy.stub()
    const offs = [on('page', () => { throw new Error('boom') }), on('page', fn)]

    emit('page', CHANGED, { id: 'p1' })
    offs.forEach((off) => off())

    expect(fn).to.have.been.calledOnceWith({ id: 'p1' }, CHANGED)
    expect(warning).to.have.been.calledOnce
  })
})

describe('resync()', () => {
  it('notifies the listeners of the passed types with (null, RECONNECT)', () => {
    const calls = []
    const offs = [
      on('page', (event, name) => calls.push(['page', event, name])),
      on('file', (event, name) => calls.push(['file', event, name])),
    ]

    resync(['page', 'file'])
    offs.forEach((off) => off())

    expect(calls).to.deep.equal([
      ['page', null, RECONNECT],
      ['file', null, RECONNECT],
    ])
  })
})

describe('resubscribe()', () => {
  it('subscribes again to the channels whose authorization failed', () => {
    const pusher = {
      allChannels: () => [
        { name: 'private-cms.page', subscribed: true },
        { name: 'private-cms.file', subscribed: false },
      ],
      subscribe: cy.stub(),
    }

    resubscribe({ connector: { pusher } })

    expect(pusher.subscribe).to.have.been.calledOnceWith('private-cms.file')
  })

  it('does nothing without a connection', () => {
    expect(() => resubscribe(null)).not.to.throw()
  })
})
