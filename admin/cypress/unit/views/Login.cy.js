import { createMemoryHistory, createRouter } from 'vue-router'
import Login from '../../../js/views/Login.vue'
import router from '../../../js/routes'
import { useSessionStore, useUserStore } from '../../../js/stores'
import { browser } from '../../../js/utils'

describe('Login', () => {
  function mountLogin(opts = {}, props = {}, authenticated = null) {
    return cy.mount(Login, {
      props,
      global: {
        plugins: [{
          install() {
            const user = useUserStore()
            user.me = false // prevent real Apollo call in created()
            authenticated && cy.stub(useSessionStore(), 'isAuthenticated').callsFake(authenticated)
          }
        }],
        ...opts,
      },
    })
  }

  it('renders the login form', () => {
    mountLogin()
    cy.get('.login').should('exist')
  })

  it('shows the card title "PagibleAI CMS"', () => {
    mountLogin()
    cy.contains('PagibleAI CMS').should('exist')
  })

  it('renders an email input field', () => {
    mountLogin()
    cy.get('input[autocomplete="username"]').should('exist')
  })

  it('renders a password input field', () => {
    mountLogin()
    cy.get('input[autocomplete="current-password"]').should('exist')
  })

  it('password field starts as type "password"', () => {
    mountLogin()
    cy.get('input[autocomplete="current-password"]').should('have.attr', 'type', 'password')
  })

  it('toggles password visibility on eye icon click', () => {
    mountLogin()
    cy.get('input[autocomplete="current-password"]').should('have.attr', 'type', 'password')
    cy.get('.v-field__append-inner .v-icon').click()
    cy.get('input[autocomplete="current-password"]').should('have.attr', 'type', 'text')
  })

  it('renders a login button', () => {
    mountLogin()
    cy.contains('button', 'Login').should('exist')
  })

  it('does not show error alert initially', () => {
    mountLogin()
    cy.get('.v-alert').should('not.be.visible')
  })

  it('shows the error message in the alert', () => {
    mountLogin().then(({ wrapper }) => {
      wrapper.findComponent(Login).vm.error = 'Invalid credentials'
      cy.get('.v-alert').should('be.visible').and('contain', 'Error: Invalid credentials')
    })
  })

  it('ignores another login while signing in', () => {
    mountLogin().then(({ wrapper }) => {
      const vm = wrapper.findComponent(Login).vm
      const login = cy.stub(useSessionStore(), 'login').returns(new Promise(() => {}))

      vm.creds = { email: 'editor@example.com', password: 'secret' }
      vm.cmslogin()
      vm.cmslogin()

      expect(login).to.have.been.calledOnce
      cy.contains('button', 'Login').should('have.class', 'v-btn--loading')
    })
  })

  it('opens the first navigation panel unless another view was requested', () => {
    const remove = router.addRoute({
      path: '/first', name: 'first', component: {}, meta: { permission: 'first:view', title: 'First', nav: { position: 10 } }
    })

    mountLogin().then(({ wrapper }) => {
      const vm = wrapper.findComponent(Login).vm
      const replace = cy.stub(router, 'replace').resolves()

      try {
        useUserStore().me = { permission: { 'page:view': true, 'first:view': true } }
        useSessionStore().urlintended = '/files'

        // the requested view is only opened once
        expect(vm.open()).to.be.true
        expect(vm.open()).to.be.true

        useUserStore().me = { permission: { 'page:view': true } }
        expect(vm.open()).to.be.true

        useUserStore().me = { permission: {} }
        expect(vm.open()).to.be.false
        expect(vm.error).to.equal('Not a CMS editor')

        expect(replace.args.flat()).to.deep.equal(['/files', '/first', '/pages'])
      } finally {
        useSessionStore().urlintended = null
        remove()
      }
    })
  })

  it('keeps the requested view if the user can not access any view', () => {
    mountLogin().then(({ wrapper }) => {
      const vm = wrapper.findComponent(Login).vm
      const replace = cy.stub(router, 'replace').resolves()

      useSessionStore().urlintended = '/pages/123'
      useUserStore().me = { permission: {} }
      expect(vm.open()).to.be.false

      useUserStore().me = { permission: { 'page:view': true } }
      expect(vm.open()).to.be.true
      expect(replace).to.have.been.calledOnceWith('/pages/123')
    })
  })

  it('opens the first panel only if the requested view is rejected', () => {
    mountLogin().then(async ({ wrapper }) => {
      const vm = wrapper.findComponent(Login).vm
      const replace = cy.stub(router, 'replace')

      // real navigation failures of vue-router
      const other = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:path(.*)', component: {} }] })
      const [cancelled] = await Promise.all([other.push('/a'), other.push('/b')])
      other.beforeEach(() => false)
      const aborted = await other.push('/c')

      const open = async (failure) => {
        replace.resetHistory()
        replace.resolves()
        replace.withArgs('/files').resolves(failure)
        useUserStore().me = { permission: { 'page:view': true } }
        useSessionStore().urlintended = '/files'
        vm.open()
        await new Promise((resolve) => setTimeout(resolve))
        return replace.args.flat()
      }

      expect(await open(aborted)).to.deep.equal(['/files', '/pages'])
      // the user opened another view in the meantime
      expect(await open(cancelled)).to.deep.equal(['/files'])
    })
  })

  it('shows the form with an error and keeps the requested view if loading it fails', () => {
    const replace = cy.stub(router, 'replace').rejects(new TypeError('Failed to fetch dynamically imported module'))

    // already signed in when the view is created
    mountLogin({}, {}, () => {
      useUserStore().me = { permission: { 'page:view': true } }
      useSessionStore().urlintended = '/pages/123'
      return Promise.resolve(true)
    })

    cy.get('.login.show').should('exist')
    cy.contains('.v-alert', 'Connection failed, please try again').should('be.visible').then(() => {
      expect(replace).to.have.been.calledOnceWith('/pages/123')
      expect(useSessionStore().urlintended).to.equal('/pages/123')
    })
  })

  it('signs out users who can not access any view', () => {
    mountLogin().then(({ wrapper }) => {
      const vm = wrapper.findComponent(Login).vm
      const logout = cy.stub(useSessionStore(), 'logout').resolves()

      cy.stub(useSessionStore(), 'login').callsFake(async () => {
        useUserStore().me = { permission: { 'page:save': true } }
      })
      vm.creds = { email: 'editor@example.com', password: 'secret' }
      vm.cmslogin()

      cy.contains('.v-alert', 'Not a CMS editor').should('be.visible').then(() => {
        expect(logout).to.have.been.calledOnce
      })
    })
  })

  describe('with single sign-on', () => {
    const urllogin = 'https://sso.example.com/login?redirect=_url_'

    beforeEach(() => {
      sessionStorage.removeItem('cms-sso')
      cy.stub(browser, 'assign').as('assign')
    })

    it('redirects to the login page of the application', () => {
      mountLogin({}, { urllogin })

      cy.get('@assign').should('have.been.calledOnce')
      cy.get('@assign')
        .its('firstCall.args.0')
        .should((url) => {
          const back = new URL(url).searchParams.get('redirect')
          expect(url).to.match(/^https:\/\/sso\.example\.com\/login\?redirect=/)
          expect(new URL(back).origin).to.equal(window.location.origin)
        })
      cy.get('input[autocomplete="current-password"]').should('not.exist')
    })

    it('stops redirecting if the last redirect did not sign in the user', () => {
      sessionStorage.setItem('cms-sso', String(Date.now()))
      mountLogin({}, { urllogin })

      cy.get('.login.show').should('exist')
      cy.contains('.v-alert', 'Login failed').should('be.visible')
      cy.get('@assign').should('not.have.been.called')

      cy.contains('button', 'Sign in').click()
      cy.get('@assign').should('have.been.calledOnce')
    })

    it('does not redirect while the server is not reachable', () => {
      mountLogin({}, { urllogin }, () => Promise.reject(new TypeError('Failed to fetch')))

      cy.get('.login.show').should('exist')
      cy.contains('.v-alert', 'Connection failed, please try again').should('be.visible')
      cy.get('@assign').should('not.have.been.called')
    })

    it('does not redirect after the user logged out', () => {
      cy.stub(window.history, 'state').value({ back: '/pages' })
      mountLogin({}, { urllogin })

      cy.get('.login.show').should('exist')
      cy.get('.v-alert').should('not.be.visible')
      cy.get('@assign').should('not.have.been.called')
    })
  })
})
