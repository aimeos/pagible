import { isProxy, reactive } from 'vue'
import { byPosition, chunked, clone, composing, debounce, formatDate, invalid, latest, stringify, uid } from '../../../js/utils'

describe('byPosition()', () => {
  it('sorts by weight with equal weights in order and entries without weight last', () => {
    const list = [{ id: 'a' }, { id: 'b', position: 200 }, { id: 'c', position: 0 }, { id: 'd', position: 200 }, { id: 'e', position: null }]

    expect(byPosition(list).map((item) => item.id)).to.deep.equal(['c', 'b', 'd', 'a', 'e'])
    expect(list[0].id).to.equal('a')
  })
})

describe('uid()', () => {
  it('returns a string of length 6', () => {
    expect(uid()).to.have.length(6)
  })

  it('first character is always a letter (A-Z or a-z)', () => {
    for (let i = 0; i < 100; i++) {
      expect(uid()[0]).to.match(/[A-Za-z]/)
    }
  })

  it('remaining characters are base64url alphabet', () => {
    for (let i = 0; i < 50; i++) {
      expect(uid()).to.match(/^[A-Za-z][A-Za-z0-9\-_]{5}$/)
    }
  })

  it('generates unique IDs on consecutive calls', () => {
    // more than the 128 IDs the old time based IDs could generate within 4 seconds
    const ids = new Set()
    for (let i = 0; i < 300; i++) {
      ids.add(uid())
    }
    expect(ids.size).to.equal(300)
  })

  it('returns a different value on each call', () => {
    const a = uid()
    const b = uid()
    expect(a).to.not.equal(b)
  })
})

describe('composing()', () => {
  it('detects key events of an input method editor', () => {
    expect(composing(new KeyboardEvent('keydown', { key: 'Enter', isComposing: true }))).to.equal(true)
    // Safari confirms the composed word after the composition ended
    expect(composing(new KeyboardEvent('keydown', { key: 'Enter', keyCode: 229 }))).to.equal(true)
    expect(composing(new KeyboardEvent('keydown', { key: 'Enter', keyCode: 13 }))).to.equal(false)
  })
})

describe('debounce()', () => {
  it('invokes the function once after the delay, coalescing rapid calls', () => {
    cy.clock().then((clock) => {
      let calls = 0
      const fn = debounce(() => { calls++ }, 300)
      fn()
      fn()
      clock.tick(300)
      expect(calls).to.equal(1)
    })
  })

  it('cancel() prevents a pending invocation', () => {
    cy.clock().then((clock) => {
      let calls = 0
      const fn = debounce(() => { calls++ }, 300)
      fn()
      fn.cancel()
      clock.tick(300)
      expect(calls).to.equal(0)
    })
  })

  it('settles superseded calls with the result of the final invocation', () => {
    cy.clock().then((clock) => {
      const fn = debounce((val) => val, 300)
      const first = fn('a')
      const second = fn('b')
      clock.tick(300)

      return Promise.all([first, second]).then((results) => {
        expect(results).to.deep.equal(['b', 'b'])
      })
    })
  })

  it('flush() runs a pending invocation immediately and only once', () => {
    cy.clock().then((clock) => {
      let calls = 0
      const fn = debounce(() => ++calls, 300)
      const pending = fn()
      fn.flush()
      expect(calls).to.equal(1)
      clock.tick(300)
      fn.flush()
      expect(calls).to.equal(1)

      return pending.then((result) => {
        expect(result).to.equal(1)
      })
    })
  })

  it('cancel() resolves the pending calls with undefined', () => {
    cy.clock().then((clock) => {
      const fn = debounce(() => 'x', 300)
      const pending = fn()
      fn.cancel()
      clock.tick(300)

      return pending.then((result) => {
        expect(result).to.equal(undefined)
      })
    })
  })
})

describe('latest()', () => {
  const settled = (promise, log, name) => promise.then(
    (value) => log.push(`${name}:${value}`),
    (error) => log.push(`${name}!${error.message}`)
  )
  const tick = () => new Promise((resolve) => setTimeout(resolve, 0))

  it('settles only the latest request', () => {
    const run = latest()
    const log = []
    let first, second

    settled(run(new Promise((resolve) => { first = resolve })), log, 'a')
    settled(run(new Promise((resolve) => { second = resolve })), log, 'b')
    second('new')
    first('old')

    return tick().then(() => expect(log).to.deep.equal(['b:new']))
  })

  it('ignores errors of older requests and passes the latest one', () => {
    const run = latest()
    const log = []

    settled(run(Promise.reject(new Error('old'))), log, 'a')
    settled(run(Promise.reject(new Error('new'))), log, 'b')

    return tick().then(() => expect(log).to.deep.equal(['b!new']))
  })

  it('cancel() makes all pending requests stale', () => {
    const run = latest()
    const log = []

    settled(run(Promise.resolve('x')).finally(() => log.push('finally')), log, 'a')
    run.cancel()

    return tick().then(() => {
      expect(log).to.deep.equal([])
      return settled(run(Promise.resolve('y')), log, 'b')
    }).then(() => expect(log).to.deep.equal(['b:y']))
  })

  it('keeps the requests of separate runners apart', () => {
    const one = latest()
    const two = latest()
    const log = []

    settled(one(Promise.resolve('x')), log, 'a')
    settled(two(Promise.resolve('y')), log, 'b')

    return tick().then(() => expect(log).to.deep.equal(['a:x', 'b:y']))
  })
})

describe('clone()', () => {
  it('deep copies plain values', () => {
    const date = new Date(0)
    const value = { a: 1, b: [{ c: 'x' }], d: null, date }
    const copy = clone(value)

    expect(copy).to.deep.equal(value)
    expect(copy).to.not.equal(value)
    expect(copy.b[0]).to.not.equal(value.b[0])
    expect(copy.date).to.not.equal(date)
  })

  it('unwraps nested reactive proxies', () => {
    const element = reactive({ data: { items: [{ title: 'a' }] } })
    element.data = { ...element.data, text: 'b' } // spread keeps "items" as a proxy

    const copy = clone(element)

    expect(copy).to.deep.equal({ data: { items: [{ title: 'a' }], text: 'b' } })
    expect(isProxy(copy.data.items)).to.equal(false)
    expect(isProxy(copy.data.items[0])).to.equal(false)
    expect(() => structuredClone(copy)).to.not.throw()
  })
})


describe('invalid()', () => {
  it('detects entries flagged with _error', () => {
    expect(invalid({ a: {}, b: { _error: true } })).to.equal(true)
    expect(invalid([{}, { _error: true }])).to.equal(true)
  })

  it('returns false without flagged entries', () => {
    expect(invalid({ a: {}, b: null })).to.equal(false)
    expect(invalid(null)).to.equal(false)
  })
})

describe('chunked()', () => {
  it('calls the function per chunk and merges the results in order', () => {
    const fn = cy.stub().callsFake((chunk) => Promise.resolve(chunk.map((id) => id * 2)))

    return chunked([1, 2, 3, 4, 5], 2, fn).then((result) => {
      expect(fn.getCalls().map((call) => call.args[0])).to.deep.equal([[1, 2], [3, 4], [5]])
      expect(result).to.deep.equal([2, 4, 6, 8, 10])
    })
  })

  it('calls nothing without IDs', () => {
    const fn = cy.stub()

    return chunked([], 2, fn).then((result) => {
      expect(fn).not.to.have.been.called
      expect(result).to.deep.equal([])
    })
  })
})

describe('stringify()', () => {
  it('returns an empty string for null and undefined', () => {
    expect(stringify(null)).to.equal('')
    expect(stringify(undefined)).to.equal('')
  })

  it('stringifies objects as JSON', () => {
    expect(stringify({ a: 1 })).to.equal('{\n  "a": 1\n}')
  })

  it('converts primitives to strings', () => {
    expect(stringify(42)).to.equal('42')
  })
})

describe('formatDate()', () => {
  it('parses the dates of the server as UTC', () => {
    const utc = new Date(Date.UTC(2026, 0, 2, 3, 4, 5))

    expect(formatDate('2026-01-02 03:04:05', 'en')).to.equal(utc.toLocaleString('en'))
    expect(formatDate('2026-01-02 03:04:05', 'en', false)).to.equal(utc.toLocaleDateString('en'))
    expect(formatDate(utc, 'en')).to.equal(utc.toLocaleString('en'))
    expect(formatDate('2026-01-02T03:04:05+00:00', 'en')).to.equal(utc.toLocaleString('en'))
  })
})
