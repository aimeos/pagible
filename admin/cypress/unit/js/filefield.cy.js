import FileField from '../../../js/filefield'

describe('filefield', () => {
  it('does not open the file without file:view permission', () => {
    const vm = {
      messages: { denied: cy.stub() },
      user: { can: () => false },
      viewStack: { openView: cy.stub() }
    }

    return FileField.methods.open.call(vm, { id: 'f1' }).then(() => {
      expect(vm.messages.denied).to.have.been.calledOnce
      expect(vm.viewStack.openView).not.to.have.been.called
    })
  })
})
