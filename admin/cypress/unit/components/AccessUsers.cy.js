import AccessUsers from '../../../js/components/AccessUsers.vue'
import { CUSTOM_ROLE } from '../../../js/roledrafts'

function mountUsers(mocks = {}) {
  return cy.mount(AccessUsers, { global: { mocks } }).then(({ wrapper }) => {
    const vm = wrapper.findComponent(AccessUsers).vm

    vm.permissionOptions = { roles: ['editor', 'publisher'], permissions: [] }
    vm.result = { id: '1', email: 'a@b.c', access: [], permissions: ['editor', 'page:view'] }

    return vm
  })
}

describe('AccessUsers', () => {
  it('keeps known roles selected next to custom permissions', () => {
    mountUsers().then((vm) => {
      expect(vm.permissionRole).to.deep.equal(['editor', CUSTOM_ROLE])
    })
  })

  it('keeps the custom entry when it is removed from the draft', () => {
    mountUsers().then((vm) => {
      vm.backendRoleDraft = [...vm.permissionRole]
      vm.draft('backendRoleDraft', ['editor'])

      expect(vm.backendRoleDraft).to.deep.equal(['editor', CUSTOM_ROLE])
      expect(vm.hasBackendRoleChanges).to.equal(false)
    })
  })

  it('detects added roles as changes', () => {
    mountUsers().then((vm) => {
      vm.draft('backendRoleDraft', ['editor', 'publisher', CUSTOM_ROLE])
      expect(vm.hasBackendRoleChanges).to.equal(true)
    })
  })

  it('shows roles which are not configured any more as selected', () => {
    mountUsers().then((vm) => {
      vm.result = { id: '1', email: 'a@b.c', access: [], permissions: ['editor', 'retired'] }

      expect(vm.isBackendPermissionCustom).to.equal(false)
      expect(vm.permissionRole).to.deep.equal(['editor', 'retired'])
      expect(vm.permissionRoleItems).to.deep.equal(['editor', 'publisher', 'retired'])
    })
  })

  it('removes roles which are not configured any more when unselected', () => {
    mountUsers().then((vm) => {
      vm.result = { id: '1', email: 'a@b.c', access: [], permissions: ['editor', 'retired', 'page:view'] }
      const calls = []
      vm.change = (...args) => calls.push(args)

      vm.changePermissionRole(['editor', CUSTOM_ROLE])

      expect(calls).to.have.length(1)
      expect(calls[0][0]).to.equal('permissions')
      expect(calls[0][1]).to.deep.equal(['page:view', 'editor'])
    })
  })

  it('applies saved roles for users stored with a mixed-case email', () => {
    const mutate = cy.stub().resolves({ data: { assignments: ['member'] } })

    mountUsers({ $apollo: { mutate } }).then(async (vm) => {
      vm.result = { id: '1', email: 'John@Example.com', access: [], permissions: [] }
      vm.email = 'john@example.com'
      vm.user.me = { email: 'x@y.z', permission: { 'user:access': true } }
      const add = cy.spy(vm.messages, 'add')

      await vm.change('access', ['member'])

      expect(vm.result.access).to.deep.equal(['member'])
      expect(add).to.have.been.calledWith('Access roles updated', 'success')
    })
  })

  it('ignores save results of another user found in the meantime', () => {
    let resolve
    const mutate = cy.stub().returns(new Promise((r) => { resolve = r }))

    mountUsers({ $apollo: { mutate } }).then(async (vm) => {
      vm.result = { id: '1', email: 'a@b.c', access: [], permissions: [] }
      vm.user.me = { email: 'x@y.z', permission: { 'user:access': true } }
      const pending = vm.change('access', ['member'])

      vm.result = { id: '2', email: 'x@y.z', access: [], permissions: [] }
      resolve({ data: { assignments: ['member'] } })
      await pending

      expect(vm.result).to.deep.equal({ id: '2', email: 'x@y.z', access: [], permissions: [] })
    })
  })

  it('only sends the writable languages if they changed', () => {
    mountUsers().then((vm) => {
      vm.result = { ...vm.result, langs: ['de'] }
      vm.langsMode = 'some'
      vm.langsDraft = ['de']
      const calls = []
      vm.change = (...args) => calls.push(args)

      vm.changePermissionRole(['publisher'])
      vm.langsDraft = ['de', 'fr']
      vm.changePermissionRole(['publisher'])

      expect(calls[0][2]).to.deep.equal({})
      expect(calls[1][2]).to.deep.equal({ langs: ['de', 'fr'] })
    })
  })

  it('allows changing the writable languages for unrestricted users only', () => {
    mountUsers().then((vm) => {
      vm.user.me = { email: 'x@y.z', permission: { 'user:permission': true }, langs: null }
      expect(vm.canLangs).to.equal(true)

      vm.user.me = { ...vm.user.me, langs: ['de'] }
      expect(vm.canLangs).to.equal(false)
    })
  })

  it('keeps unsaved language changes when the permission catalog arrives', () => {
    const query = cy.stub().resolves({ data: { permissions: { roles: ['editor', 'publisher'], permissions: [] } } })

    mountUsers({ $apollo: { query } }).then(async (vm) => {
      // the drafts are synced with the found user like after searching
      vm.result = { ...vm.result, langs: ['de'] }
      vm.sync()
      vm.langsDraft = ['de', 'fr']

      await vm.loadPermissions()

      expect(vm.langsDraft).to.deep.equal(['de', 'fr'])
      expect(vm.hasLangsChanges).to.equal(true)
      expect(vm.backendRoleDraft).to.deep.equal(vm.permissionRole)
    })
  })

  it('keeps unsaved role changes when the permission catalog arrives', () => {
    const query = cy.stub().resolves({ data: { permissions: { roles: ['editor', 'publisher'], permissions: [] } } })

    mountUsers({ $apollo: { query } }).then(async (vm) => {
      vm.backendRoleDraft = ['publisher']

      await vm.loadPermissions()

      expect(query).to.have.been.calledOnce
      expect(vm.backendRoleDraft).to.deep.equal(['publisher'])
    })
  })

  it('allows changing the roles of users within the own languages only', () => {
    mountUsers().then((vm) => {
      vm.user.me = { email: 'x@y.z', permission: { 'user:permission': true }, langs: null }
      expect(vm.canRoles).to.equal(true)

      vm.user.me = { ...vm.user.me, langs: ['de', 'fr'] }
      vm.result = { ...vm.result, langs: null }
      expect(vm.canRoles).to.equal(false)

      vm.result = { ...vm.result, langs: ['de', 'it'] }
      expect(vm.canRoles).to.equal(false)

      vm.result = { ...vm.result, langs: ['de'] }
      expect(vm.canRoles).to.equal(true)
    })
  })

  it('denies creating users without user:create permission', () => {
    const mutate = cy.stub().resolves({ data: {} })

    mountUsers({ $apollo: { mutate } }).then(async (vm) => {
      vm.user.me = { email: 'x@y.z', permission: { 'user:access': true } }
      vm.email = 'new@example.com'
      const denied = cy.stub(vm.messages, 'denied')

      await vm.createUser()

      expect(denied).to.have.been.calledOnce
      expect(mutate).not.to.have.been.called
    })
  })
})
