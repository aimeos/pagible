import { contentSelection } from '../../../js/contentselection'

describe('contentSelection', () => {
  function selection(canSave) {
    const content = [{ id: 'a', type: 'text' }, { id: 'b', type: 'text' }]
    const vm = {
      ...contentSelection.data(),
      canSave,
      content,
      $emit: cy.stub(),
      collapse: cy.stub(),
      messages: { denied: cy.stub() }
    }

    for (const [name, fn] of Object.entries(contentSelection.methods)) {
      vm[name] = fn.bind(vm)
    }

    vm.select(content[0])
    return vm
  }

  it('removes the selected elements', () => {
    const vm = selection(true)

    vm.purge()
    expect(vm.$emit).to.have.been.calledOnceWith('update:content', [vm.content[1]])
  })

  it('does not remove elements without page:save permission', () => {
    const vm = selection(false)

    vm.purge()
    expect(vm.messages.denied).to.have.been.calledOnce
    expect(vm.$emit).not.to.have.been.called
    expect(vm.selected.size).to.equal(1)
  })
})
