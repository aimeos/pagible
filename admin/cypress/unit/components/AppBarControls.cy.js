import AppBarControls from '../../../js/components/AppBarControls.vue'
import { useMessageStore, useSessionStore, useSettingStore, useUserStore, useViewStack } from '../../../js/stores'

const stubs = {
}

function mountControls(perms = {}) {
  return cy.mount(AppBarControls, {
    global: { stubs },
  }).then(() => {
    const user = useUserStore()
    user.me = { permission: perms }
  })
}

describe('AppBarControls', () => {
  it('renders the theme toggle button', () => {
    mountControls()
    cy.get('button.btn-darkmode').should('exist')
  })

  it('renders the language switch button', () => {
    mountControls()
    cy.get('.btn-language button').should('exist')
  })

  it('renders the theme toggle with sun or moon icon', () => {
    mountControls()
    cy.get('button.btn-darkmode .v-icon').should('exist')
  })

  it('shows the user menu of the current user in the user store', () => {
    mountControls().then(() => {
      useUserStore().me = { name: 'Editor', permission: {} }
    })
    cy.get('button.icon').should('exist')

    cy.then(() => {
      useUserStore().me = null
    })
    cy.get('button.icon').should('not.exist')
  })

  it('does not save the current language again', () => {
    cy.mount(AppBarControls, { global: { stubs } }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(AppBarControls).vm
      const save = cy.stub(useSettingStore(), 'saveData')

      return vm.change(vm.i18n.current).then(() => {
        expect(save).not.to.have.been.called
      })
    })
  })

  it('shows an error and opens the login page if logging out fails', () => {
    const push = cy.stub()

    cy.mount(AppBarControls, {
      global: { stubs, mocks: { $router: { push } } },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(AppBarControls).vm
      const error = cy.stub(useMessageStore(), 'error')

      useSessionStore().logout = () => Promise.reject(new Error('offline'))

      return vm.logout().then(() => {
        expect(error).to.have.been.calledWith('Logout failed')
        expect(push).to.have.been.calledWith({ name: 'login' })
      })
    })
  })

  it('asks for unsaved changes before logging out and stays if cancelled', () => {
    const push = cy.stub()

    cy.mount(AppBarControls, {
      global: { stubs, mocks: { $router: { push } } },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(AppBarControls).vm
      const logout = cy.stub(useSessionStore(), 'logout').resolves()
      const confirm = cy.stub(useViewStack(), 'confirm').resolves(false)

      return vm.logout().then(() => {
        expect(confirm).to.have.been.calledOnce
        expect(logout).not.to.have.been.called
        expect(push).not.to.have.been.called
      })
    })
  })

  it('logs out after the unsaved changes are saved or discarded', () => {
    const push = cy.stub()

    cy.mount(AppBarControls, {
      global: { stubs, mocks: { $router: { push } } },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(AppBarControls).vm
      const logout = cy.stub(useSessionStore(), 'logout').resolves()
      cy.stub(useViewStack(), 'confirm').resolves(true)

      return vm.logout().then(() => {
        expect(logout).to.have.been.calledOnce
        expect(push).to.have.been.calledWith({ name: 'login' })
      })
    })
  })
})
