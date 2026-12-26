import { contentShare } from '../../../js/contentshare'

describe('contentShare', () => {
  function share(content, canSave = true, mutate = cy.stub()) {
    const vm = {
      canSave,
      content,
      elements: { e1: { type: 'text', data: { text: 'Shared' } } },
      item: { lang: 'en' },
      sharing: new Set(),
      edit: null,
      $apollo: { mutate },
      $emit: cy.stub(),
      $gettext: (msg) => msg,
      messages: { add: cy.stub(), denied: cy.stub(), error: cy.stub() },
      user: { can: () => true },
      entry: (type, props) => ({ id: 'new', group: 'main', type, ...props }),
      title: () => 'Title'
    }

    for (const [name, fn] of Object.entries(contentShare.methods)) {
      vm[name] = fn.bind(vm)
    }

    return vm
  }

  it('does not share or unshare without page:save permission', () => {
    const vm = share([{ id: 'c1', type: 'text', data: {} }, { id: 'c2', type: 'reference', refid: 'e1' }], false)

    vm.share(0)
    vm.unshare(1)

    expect(vm.messages.denied).to.have.been.calledTwice
    expect(vm.$apollo.mutate).not.to.have.been.called
    expect(vm.$emit).not.to.have.been.called
  })

  it('only unshares elements with files if the user may see files', () => {
    const vm = share([{ id: 'c1', type: 'reference', refid: 'e1' }, { id: 'c2', type: 'reference', refid: 'e2' }])
    vm.elements.e2 = { type: 'image', data: { file: { id: 'f1', type: 'file' } } }

    expect(vm.canUnshare(vm.content[1])).to.equal(true)

    vm.user.can = (action) => action !== 'file:view'
    expect(vm.canUnshare(vm.content[0])).to.equal(true)
    expect(vm.canUnshare(vm.content[1])).to.equal(false)

    vm.unshare(1)
    expect(vm.messages.denied).to.have.been.calledOnce
    expect(vm.$emit).not.to.have.been.called

    vm.unshare(0)
    expect(vm.$emit).to.have.been.calledOnce
  })

  it('marks the reference of the shared element as changed', () => {
    const mutate = cy.stub().resolves({ data: { addElement: { id: 'e2', data: '{}' } } })
    const vm = share([{ id: 'c1', type: 'text', data: {} }], true, mutate)

    return vm.share(0).then(() => {
      expect(vm.$emit.firstCall.args[1][0]).to.include({ id: 'c1', type: 'reference', refid: 'e2', _changed: true })
    })
  })

  it('uses the known files of the page for the shared element', () => {
    const data = { file: { id: 'f1', type: 'file' }, other: { id: 'hidden', type: 'file' } }
    const mutate = cy.stub().resolves({ data: { addElement: { id: 'e2', data: JSON.stringify(data) } } })
    const vm = share([{ id: 'c1', type: 'text', data }], true, mutate)
    const file = { id: 'f1', path: 'draft.jpg' }
    vm.edit = { assets: { f1: file, f2: { id: 'f2' } }, addElements: cy.stub() }

    return vm.share(0).then(() => {
      expect(vm.messages.error).not.to.have.been.called
      expect(vm.edit.addElements.firstCall.args[0].files).to.deep.equal([file])
      expect(vm.$emit.firstCall.args[1][0]).to.include({ type: 'reference', refid: 'e2' })
    })
  })

  it('marks the local copy of a shared element as changed', () => {
    const vm = share([{ id: 'c1', type: 'reference', refid: 'e1' }])

    vm.unshare(0)
    expect(vm.$emit.firstCall.args[1][0]).to.include({ id: 'c1', type: 'text', _changed: true })
  })
})
