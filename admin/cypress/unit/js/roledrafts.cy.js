import { roleDrafts } from '../../../js/roledrafts'

describe('roleDrafts', () => {
  function drafts(props = {}) {
    const vm = {
      canAccess: true,
      canLangs: false,
      canRoles: false,
      hasBackendRoleChanges: true,
      hasFrontendRoleChanges: false,
      hasLangsChanges: true,
      result: { id: '1', access: [], permissions: [] },
      savingPermissions: false,
      $apollo: { mutate: cy.stub().resolves({ data: { assignments: ['editor'] } }) },
      messages: { add: cy.stub(), denied: cy.stub(), error: cy.stub() },
      ...props
    }

    for (const name of ['applyRoleChanges', 'change', 'changePermissionRole', 'isRole', 'selectionEqual']) {
      vm[name] = roleDrafts.methods[name].bind(vm)
    }

    return vm
  }

  it('saves no backend roles if the user may not change the roles of the found user', () => {
    const vm = drafts()

    return vm.applyRoleChanges().then(() => {
      expect(vm.$apollo.mutate).not.to.have.been.called
    })
  })

  it('denies changing the writable languages without permission', () => {
    const vm = drafts({ canRoles: true })

    return vm.change('permissions', ['editor'], { langs: ['de'] }).then(() => {
      expect(vm.messages.denied).to.have.been.calledOnce
      expect(vm.$apollo.mutate).not.to.have.been.called
    })
  })

  it('denies changing the frontend roles without permission', () => {
    const vm = drafts({ canAccess: false })

    return vm.change('access', ['member']).then(() => {
      expect(vm.messages.denied).to.have.been.calledOnce
      expect(vm.$apollo.mutate).not.to.have.been.called
    })
  })
})
