import { contentRefine } from '../../../js/contentrefine'

function refiner(content, refined) {
  let resolve
  const vm = {
    ...contentRefine.data(),
    chat: 'Improve',
    content,
    section: 'main',
    item: { lang: 'en', type: 'page' },
    user: { can: () => true, canLang: () => true },
    messages: { add: cy.stub(), error: cy.stub(), denied: cy.stub() },
    $gettext: (msg) => msg,
    $emit: cy.stub(),
    $apollo: { mutate: () => new Promise((res) => (resolve = res)) }
  }

  const promise = contentRefine.methods.refine.call(vm)
  return { vm, promise, respond: () => resolve({ data: { refine: JSON.stringify(refined) } }) }
}

describe('contentRefine', () => {
  it('denies refining without the save permission of the language', () => {
    const vm = {
      ...contentRefine.data(),
      chat: 'Improve',
      content: [],
      item: { lang: 'de', type: 'page' },
      user: { can: () => true, canLang: (perm, lang) => lang !== 'de' },
      messages: { denied: cy.stub() },
      $apollo: { mutate: cy.stub() }
    }

    contentRefine.methods.refine.call(vm)

    expect(vm.messages.denied).to.have.been.calledOnce
    expect(vm.$apollo.mutate).not.to.have.been.called
  })

  it('discards the response after unmounting', () => {
    const content = [{ id: 'a', type: 'text', group: 'main', data: { text: 'a' } }]
    const { vm, promise, respond } = refiner(content, [{ id: 'a', type: 'text', data: { text: 'A' } }])

    contentRefine.beforeUnmount.call(vm)
    respond()

    return promise.then(() => {
      expect(vm.$emit).not.to.have.been.called
      expect(vm.refined).to.equal(false)
      expect(vm.refinedTimer).to.equal(null)
    })
  })

  it('ignores the key order and UI state when detecting changes', () => {
    const content = [{ id: 'a', type: 'text', group: 'main', data: { text: 'x', level: 1 }, _changed: false }]
    const { vm, promise, respond } = refiner(content, [{ data: { level: 1, text: 'x' }, group: 'main', type: 'text', id: 'a' }])

    respond()

    return promise.then(() => {
      const list = vm.$emit.firstCall.args[1]
      expect(list[0]).not.to.have.property('_changed')
      expect(vm.messages.add).not.to.have.been.called
    })
  })

  it('keeps the elements edited during the request', () => {
    const content = [
      { id: 'a', type: 'text', group: 'main', data: { text: 'a' } },
      { id: 'b', type: 'text', group: 'main', data: { text: 'b' } },
      { id: 'c', type: 'text', group: 'main', data: { text: 'c' } }
    ]
    const { vm, promise, respond } = refiner(content, [
      { id: 'a', type: 'text', data: { text: 'A' } },
      { id: 'b', type: 'text', data: { text: 'B' } },
      { id: 'c', type: 'text', data: { text: 'C' } }
    ])

    const edited = { id: 'a', type: 'text', group: 'main', data: { text: 'mine' } }
    const added = { id: 'd', type: 'text', group: 'main', data: { text: 'new' } }
    // "a" is edited, "c" removed and "d" added while the request runs
    vm.content = [edited, content[1], added]
    respond()

    return promise.then(() => {
      const list = vm.$emit.firstCall.args[1]

      expect(list.map((item) => item.id)).to.deep.equal(['a', 'b', 'd'])
      expect(list[0]).to.equal(edited)
      expect(list[1].data.text).to.equal('B')
      expect(list[1]._changed).to.equal(true)
      expect(list[2]).to.equal(added)
      expect(vm.messages.add).to.have.been.calledWith('Elements changed during the refinement were kept unchanged', 'info')
    })
  })
  it('keeps the elements removed by the AI but edited during the request', () => {
    const content = [
      { id: 'a', type: 'text', group: 'main', data: { text: 'a' } },
      { id: 'b', type: 'text', group: 'main', data: { text: 'b' } },
      { id: 'c', type: 'text', group: 'main', data: { text: 'c' } }
    ]
    const { vm, promise, respond } = refiner(content, [{ id: 'c', type: 'text', data: { text: 'C' } }])

    const edited = { id: 'a', type: 'text', group: 'main', data: { text: 'mine' } }
    // "a" is edited and "b" unchanged while the request runs, the AI removes both
    vm.content = [edited, content[1], content[2]]
    respond()

    return promise.then(() => {
      const list = vm.$emit.firstCall.args[1]

      expect(list.map((item) => item.id)).to.deep.equal(['a', 'c'])
      expect(list[0]).to.equal(edited)
      expect(vm.messages.add).to.have.been.calledWith('Elements changed during the refinement were kept unchanged', 'info')
    })
  })
})
