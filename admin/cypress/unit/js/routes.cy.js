import { nextTick } from 'vue'
import router, { guard, panels } from '../../../js/routes'
import gettext, { ready } from '../../../js/i18n'
import { useMessageStore, useSessionStore, useUserStore, useViewStack } from '../../../js/stores'
import { ask, close, modal } from '../../../js/modal'

describe('guard()', () => {
  afterEach(() => {
    gettext.translations = {}
    gettext.current = 'en'
  })

  it('translates raw route titles when catalogs change', async () => {
    await ready
    gettext.translations = { de: { Login: 'Anmeldung' } }
    gettext.current = 'de'

    await router.push({ path: '/', query: { test: 'translated-title' } })
    expect(document.title).to.equal('Anmeldung — PagibleAI CMS')

    gettext.translations = { de: { Login: 'Neue Anmeldung' } }
    await nextTick()

    expect(document.title).to.equal('Neue Anmeldung — PagibleAI CMS')
  })

  it('dismisses all open dialogs after navigating', async () => {
    const results = [ask({}, {}), ask({}, {})]

    await router.push({ path: '/', query: { test: 'dismiss-dialog' } })
    expect(await Promise.all(results)).to.deep.equal([false, false])
    expect(modal.show).to.equal(false)
  })

  it('keeps the views and dialogs if the navigation is cancelled', async () => {
    const stack = useViewStack()
    const view = { dirty: true }
    const result = ask({}, {})
    document.title = 'Unchanged'
    cy.stub(stack, 'confirm').resolves(false)
    stack.stack = [view]

    try {
      await router.push({ path: '/', query: { test: 'cancelled' } })

      expect(stack.stack).to.deep.equal([view])
      expect(document.title).to.equal('Unchanged')
      expect(modal.show).to.equal(true)
    } finally {
      stack.stack = []
      close()
    }

    expect(await result).to.equal(false)
  })

  it('closes the dialog in front instead of navigating back', async () => {
    const state = window.history.state
    const results = [ask({}, {}), ask({}, {})]

    // the browser already changed the history entry when the guard runs for Back/Forward
    window.history.replaceState({ ...state, current: '/pages' }, '')

    try {
      const result = await guard({ fullPath: '/pages', matched: [], meta: {} }, { matched: [{}] })

      expect(result).to.equal(false)
      expect(await results[1]).to.equal(false)
      expect(modal.show).to.equal(true)
    } finally {
      window.history.replaceState(state, '')
      close()
    }
  })

  it('allows public routes without authentication or permission checks', async () => {
    const user = useUserStore()
    const isAuthenticated = cy.stub(useSessionStore(), 'isAuthenticated').resolves(false)
    const can = cy.stub(user, 'can').returns(false)

    const result = await guard({
      fullPath: '/public',
      matched: [{ meta: {} }],
      meta: {},
      name: 'public',
    })

    expect(result).to.equal(undefined)
    expect(isAuthenticated).not.to.have.been.called
    expect(can).not.to.have.been.called
  })

  it('redirects unauthenticated protected routes to login', async () => {
    const user = useUserStore()
    cy.stub(useSessionStore(), 'isAuthenticated').resolves(false)

    const result = await guard({
      fullPath: '/pages',
      matched: [{ meta: { auth: true } }],
      meta: { auth: true },
      name: 'page:view',
    })

    expect(useSessionStore().urlintended).to.equal('/pages')
    expect(result).to.deep.equal({ name: 'login' })
  })

  it('stays on the current page if the server is not reachable', async () => {
    cy.stub(useSessionStore(), 'isAuthenticated').rejects(new TypeError('Failed to fetch'))
    const to = { fullPath: '/pages', matched: [{ meta: { auth: true } }], meta: { auth: true }, name: 'page:view' }

    expect(await guard(to, { matched: [{ meta: {} }] })).to.equal(false)
    expect(useMessageStore().queue.at(-1)?.text).to.equal('Connection failed, please try again')
    expect(useSessionStore().urlintended).to.equal(null)

    // nothing to stay on when the admin is opened
    expect(await guard(to, { matched: [] })).to.deep.equal({ name: 'login' })
    expect(useSessionStore().urlintended).to.equal('/pages')
  })

  it('stays on the current page if the session check fails', async () => {
    cy.stub(useSessionStore(), 'isAuthenticated').rejects(new Error('Too many requests'))
    const to = { fullPath: '/pages', matched: [{ meta: { auth: true } }], meta: { auth: true }, name: 'page:view' }

    expect(await guard(to, { matched: [{ meta: {} }] })).to.equal(false)
    expect(useMessageStore().queue.at(-1)?.text).to.equal('Error checking the session, please try again')
    expect(useSessionStore().urlintended).to.equal(null)
  })

  it('cancels the navigation when unsaved changes are kept', async () => {
    const confirm = cy.stub(useViewStack(), 'confirm').resolves(false)
    cy.stub(useSessionStore(), 'isAuthenticated').resolves(true)
    cy.stub(useUserStore(), 'can').returns(true)

    const result = await guard({ fullPath: '/pages', matched: [{ meta: { auth: true } }], meta: { auth: true }, name: 'page:view' })

    expect(confirm).to.have.been.calledOnce
    expect(result).to.equal(false)
  })

  it('keeps unsaved changes if the target page is not permitted', async () => {
    const confirm = cy.stub(useViewStack(), 'confirm').resolves(true)
    cy.stub(useSessionStore(), 'isAuthenticated').resolves(true)
    const can = cy.stub(useUserStore(), 'can').returns(false)

    const result = await guard({ fullPath: '/access', matched: [{ meta: { auth: true } }], meta: { auth: true }, name: 'access:view' })

    expect(can).to.have.been.calledWith('access:view')
    expect(confirm).not.to.have.been.called
    expect(result).to.equal(false)
  })

  it('keeps unsaved changes if the server is not reachable', async () => {
    const confirm = cy.stub(useViewStack(), 'confirm').resolves(true)
    cy.stub(useSessionStore(), 'isAuthenticated').rejects(new TypeError('Failed to fetch'))

    const result = await guard({ fullPath: '/pages', matched: [{ meta: { auth: true } }], meta: { auth: true }, name: 'page:view' }, { matched: [{ meta: {} }] })

    expect(confirm).not.to.have.been.called
    expect(result).to.equal(false)
  })

  it('asks for unsaved changes before leaving to public routes', async () => {
    const confirm = cy.stub(useViewStack(), 'confirm').resolves(false)

    expect(await guard({ fullPath: '/login', matched: [{ meta: {} }], meta: {}, name: 'login' })).to.equal(false)
    expect(confirm).to.have.been.calledOnce
  })
})

describe('panels()', () => {
  it('returns the permitted panels in declaration order with plugin panels last', () => {
    const remove = router.addRoute({ path: '/shop', name: 'shop', component: {}, meta: { permission: 'shop:view', title: 'Shop', nav: { svg: '<svg/>' } } })
    useUserStore().me = { permission: { 'page:view': true, 'element:view': true, 'access:view': true, 'shop:view': true } }

    try {
      const list = panels()

      expect(list.map((panel) => panel.name)).to.deep.equal(['page:view', 'element:view', 'access:view', 'shop'])
      expect(list[0]).to.include({ key: 'p', path: '/pages', title: 'Pages', label: 'Go to pages' })
      expect(list[0].keys).to.deep.equal(['G', 'P'])
      expect(list[3]).to.include({ svg: '<svg/>', title: 'Shop', keys: null })
    } finally {
      remove()
    }
  })

  it('only returns the granted panels if the user has panel permissions', () => {
    const remove = router.addRoute({ path: '/shop', name: 'shop', component: {}, meta: { permission: 'shop:view', title: 'Shop', nav: {} } })
    const base = { 'page:view': true, 'file:view': true, 'element:view': true, 'shop:view': true }
    const names = (permission) => {
      useUserStore().me = { permission: { ...base, ...permission } }
      return panels().map((panel) => panel.name)
    }

    try {
      expect(names({ 'panel:pages': false, 'panel:shop': false })).to.deep.equal(['page:view', 'file:view', 'element:view', 'shop'])
      expect(names({ 'panel:pages': true, 'panel:files': false })).to.deep.equal(['page:view'])
      expect(names({ 'panel:pages': true, 'panel:shop': true })).to.deep.equal(['page:view', 'shop'])
      // the permission of the panel itself is still required
      expect(names({ 'panel:pages': true, 'panel:settings': true })).to.deep.equal(['page:view'])
      // users can still log in if none of the granted panels can be accessed
      expect(names({ 'panel:settings': true })).to.deep.equal(['page:view', 'file:view', 'element:view', 'shop'])
    } finally {
      remove()
    }
  })

  it('sorts the panels by position and appends panels without position', () => {
    const route = (name, position) => ({ path: '/' + name, name, component: {}, meta: { permission: name, title: name, nav: { position } } })
    const removes = [
      router.addRoute(route('last', null)),
      router.addRoute(route('first', 0)),
      router.addRoute(route('between', 150)),
      router.addRoute(route('same', 100))
    ]
    useUserStore().me = { permission: { 'page:view': true, 'file:view': true, last: true, first: true, between: true, same: true } }

    try {
      expect(panels().map((panel) => panel.name)).to.deep.equal(['first', 'page:view', 'same', 'between', 'file:view', 'last'])
    } finally {
      removes.forEach((remove) => remove())
    }
  })
})
