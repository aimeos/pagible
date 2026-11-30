import { copyText } from '../../../js/clipboard'
import { contentClipboard } from '../../../js/contentclipboard'
import { useClipboardStore, useMessageStore } from '../../../js/stores'

describe('copyText()', () => {
  beforeEach(() => {
    // the message store needs an active pinia instance
    cy.mount({ render: () => null })
    cy.then(() => (useMessageStore().queue = []))
  })

  it('copies the text and shows a success message', () => {
    const writeText = cy.stub().resolves()
    cy.stub(navigator, 'clipboard').value({ writeText })

    cy.then(() => copyText('hello')).then((result) => {
      expect(result).to.equal(true)
      expect(writeText).to.have.been.calledOnceWith('hello')
      expect(useMessageStore().queue.map((m) => [m.text, m.color])).to.deep.equal([['Copied to clipboard', 'success']])
    })
  })

  it('shows an error message if copying fails', () => {
    cy.stub(navigator, 'clipboard').value({ writeText: () => Promise.reject(new Error('denied')) })

    cy.then(() => copyText('hello')).then((result) => {
      expect(result).to.equal(false)
      expect(useMessageStore().queue[0].color).to.equal('error')
    })
  })

  it('shows an error message without clipboard', () => {
    cy.stub(navigator, 'clipboard').value(undefined)

    cy.then(() => copyText('hello')).then((result) => {
      expect(result).to.equal(false)
      expect(useMessageStore().queue.map((m) => m.text)).to.deep.equal(['Error copying to clipboard'])
    })
  })
})

describe('contentClipboard', () => {
  function content(list, canSave = true) {
    const vm = {
      canSave,
      messages: useMessageStore(),
      $options: { clip: 'page-content' },
      $emit: cy.stub(),
      $gettext: (msg) => msg,
      clipboard: useClipboardStore(),
      selection: () => list,
      without: (items) => list.filter((el) => !items.includes(el))
    }

    for (const [name, fn] of Object.entries(contentClipboard.methods)) {
      vm[name] = fn.bind(vm)
    }

    return vm
  }

  beforeEach(() => {
    // the clipboard store needs an active pinia instance
    cy.mount({ render: () => null })
    cy.then(() => (useMessageStore().queue = []))
  })

  it('cuts the copied elements', () => {
    const vm = content([{ id: 'a', type: 'text' }])

    vm.cut()
    expect(vm.$emit).to.have.been.calledOnceWith('update:content', [])
    expect(vm.clipboard.get('page-content')).to.deep.equal([{ id: null, type: 'text' }])
  })

  it('keeps the elements and shows an error if they are too large', () => {
    const vm = content([{ id: 'a', type: 'text', data: { text: 'a'.repeat(256 * 1024) } }])

    vm.cut()
    expect(vm.$emit).not.to.have.been.called
    expect(useMessageStore().queue.map((m) => [m.text, m.color])).to.deep.equal([['The selection is too large for the clipboard', 'error']])
  })

  it('pastes independent copies of the clipboard elements', () => {
    const vm = content([{ id: 'a', type: 'text', data: { text: 'a' } }])
    vm.content = []
    vm.section = 'main'

    vm.copy()
    vm.paste()
    vm.paste()

    const first = vm.$emit.firstCall.args[1][0]
    const second = vm.$emit.secondCall.args[1][0]

    expect(first).to.include({ group: 'main', _changed: true })
    expect(first.data).not.to.equal(second.data)
    expect(first.data).not.to.equal(vm.clipboard.get('page-content')[0].data)
  })

  it('copies but does not cut or paste without page:save permission', () => {
    const vm = content([{ id: 'a', type: 'text' }], false)
    vm.content = []

    expect(vm.copy()).to.have.length(1)
    vm.cut()
    vm.paste()

    expect(vm.$emit).not.to.have.been.called
    expect(useMessageStore().queue.map((m) => m.text)).to.deep.equal(['Permission denied', 'Permission denied'])
  })
})

describe('useClipboardStore', () => {
  beforeEach(() => {
    // the clipboard store needs an active pinia instance
    cy.mount({ render: () => null })
    cy.then(() => (useMessageStore().queue = []))
  })

  it('skips strings and objects larger than the maximum size', () => {
    const store = useClipboardStore()

    expect(store.set('text', 'a'.repeat(256 * 1024))).to.be.false
    expect(store.set('list', ['a'.repeat(256 * 1024)])).to.be.false
    expect(store.get('text')).to.be.null
    expect(store.set('text', 'a')).to.be.true
    expect(store.set('text', null)).to.be.true
  })

  it('shows an error if the value is too large to put', () => {
    const store = useClipboardStore()

    expect(store.put('text', 'a'.repeat(256 * 1024))).to.be.false
    expect(useMessageStore().queue.map((m) => [m.text, m.color])).to.deep.equal([['The selection is too large for the clipboard', 'error']])
    expect(store.put('text', 'a')).to.be.true
    expect(store.get('text')).to.equal('a')
    expect(useMessageStore().queue).to.have.length(1)
  })
})
