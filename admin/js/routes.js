/**
 * @license MIT, https://opensource.org/license/mit
 */

import { watch } from 'vue'
import { mdiCogOutline, mdiFileTree, mdiFolderMultipleImage, mdiKeyVariant, mdiShareVariant } from '@mdi/js'
import { createRouter, createWebHistory } from 'vue-router'
import { useClipboardStore, useSessionStore, useUserStore, useMessageStore, usePluginStore, useViewStack } from './stores'
import { urladmin } from './config'
import { connectionError, unreachable } from './graphql'
import gettext, { pluginLabel } from './i18n'
import { close, dismiss, modal } from './modal'
import { byPosition } from './utils'

const itemProps = (route) => ({ initial: { id: route.params.id } })

const router = createRouter({
  history: createWebHistory(urladmin),
  // navigation panels must be registered as "panel:<path>" permission in AdminServiceProvider.php
  routes: [
    {
      path: '/',
      name: 'login',
      component: () => import('./views/Login.vue'),
      meta: {
        title: 'Login'
      }
    },
    {
      path: '/pages',
      name: 'page:view',
      component: () => import('./views/PageList.vue'),
      props: { type: 'page' },
      meta: {
        auth: true,
        title: 'Pages',
        nav: { icon: mdiFileTree, key: 'p', position: 100, label: 'Go to pages' }
      }
    },
    {
      path: '/pages/:id',
      name: 'page:detail',
      component: () => import('./views/PageDetail.vue'),
      props: itemProps,
      meta: {
        auth: true,
        permission: 'page:view',
        title: 'Page'
      }
    },
    {
      path: '/files',
      name: 'file:view',
      component: () => import('./views/ListView.vue'),
      props: { type: 'file' },
      meta: {
        auth: true,
        title: 'Media',
        nav: { icon: mdiFolderMultipleImage, key: 'm', position: 200, label: 'Go to media' }
      }
    },
    {
      path: '/files/:id',
      name: 'file:detail',
      component: () => import('./views/FileDetail.vue'),
      props: itemProps,
      meta: {
        auth: true,
        permission: 'file:view',
        title: 'File'
      }
    },
    {
      path: '/elements',
      name: 'element:view',
      component: () => import('./views/ListView.vue'),
      props: { type: 'element' },
      meta: {
        auth: true,
        title: 'Shared elements',
        nav: { icon: mdiShareVariant, key: 'e', position: 300, label: 'Go to shared elements' }
      }
    },
    {
      path: '/elements/:id',
      name: 'element:detail',
      component: () => import('./views/ElementDetail.vue'),
      props: itemProps,
      meta: {
        auth: true,
        permission: 'element:view',
        title: 'Element'
      }
    },
    {
      path: '/access',
      name: 'access:view',
      component: () => import('./views/AccessList.vue'),
      meta: {
        auth: true,
        permission: ['access:view', 'user:access', 'user:permission', 'user:create'],
        title: 'Users',
        nav: { icon: mdiKeyVariant, key: 'u', position: 400, label: 'Go to users' }
      }
    },
    {
      path: '/settings',
      name: 'setting:view',
      component: () => import('./views/SettingsView.vue'),
      meta: {
        auth: true,
        title: 'Settings',
        nav: { icon: mdiCogOutline, key: 's', position: 500, label: 'Go to settings' }
      }
    }
  ]
})

// checks if the user may access the route
function permitted(route) {
  return useUserStore().can(route.meta.permission || route.name)
}

// returns the navigation result if the route can't be accessed, undefined otherwise
async function access(to, from) {
  let failed = null
  const authenticated = await useSessionStore().isAuthenticated().catch((error) => {
    failed = error
    return false
  })

  // being offline or a server error doesn't mean signed out, the user stays on the current page if there's one
  if (failed && from?.matched.length) {
    useMessageStore().add(
      unreachable(failed) ? connectionError() : gettext.$gettext('Error checking the session, please try again'),
      'error'
    )
    return false
  }

  if (!authenticated) {
    useSessionStore().urlintended = to.fullPath
    return { name: 'login' }
  }

  if (!permitted(to)) {
    useMessageStore().add(
      gettext.$gettext('You do not have permission to access %{path}', { path: to.fullPath }),
      'error'
    )
    return false
  }
}

export async function guard(to, from) {
  // the browser's Back/Forward buttons close the dialog in front instead of leaving the view; Vuetify does that
  // too but not for history entries added by router.replace(), e.g. the list view opened after the login
  if (modal.show && from?.matched.length && window.history.state?.current === to.fullPath) {
    close()
    return false
  }

  // checked first, discarded changes would be lost even if the navigation is cancelled afterwards
  if (to.matched.some((record) => record.meta.auth)) {
    const result = await access(to, from)

    if (result !== undefined) {
      return result
    }
  }

  // the redirect to the login page asks for the unsaved changes in its own navigation
  if (!(await useViewStack().confirm())) {
    return false
  }
}

router.beforeEach(guard)

function title(route) {
  const value = route.meta.title
    ? pluginLabel({ label: route.meta.title, i18n: route.meta.i18n })
    : route.path
  document.title = value + ' — PagibleAI CMS'
}

router.afterEach((to, from, failure) => {
  // a cancelled or failed navigation stays on the current view with its dialogs, views and clipboard
  if (failure) return

  title(to)

  // dialogs opened by ask() for the previous view resolve with false, so their result isn't applied to the new one
  dismiss()

  useViewStack().stack = []

  const toSection = to.name?.split(':')[0]
  const fromSection = from.name?.split(':')[0]

  if (toSection !== fromSection) {
    useClipboardStore().$reset()
  }
})

/**
 * Registers a route for each plugin navigation panel.
 *
 * Called from main.js after the Pinia plugin is installed, so usePluginStore()
 * has an active Pinia. Each route carries a name and meta.permission so the
 * global beforeEach guard above enforces access just like the built-in routes.
 */
export function addPluginRoutes() {
  const plugin = usePluginStore()

  for (const [key, panel] of Object.entries(plugin.panels)) {
    router.addRoute({
      path: '/' + key,
      name: key,
      component: () => import('./views/PluginPanel.vue'),
      props: { panel },
      meta: {
        auth: true,
        permission: panel.permission,
        title: panel.label,
        i18n: panel.i18n,
        nav: { svg: panel.icon, position: panel.position }
      }
    })
  }
}

/**
 * Returns the navigation panels the user may access, ordered by their "position" weight
 * Users with "panel:*" permissions only see these panels, the views stay accessible by URL
 * Panels without position follow in the order they are added, equal weights keep that order too
 * "key" is the second key after "g" navigating to the panel, plugin panels have none
 */
export function panels() {
  const permission = useUserStore().me?.permission || {}
  const granted = Object.keys(permission).filter((name) => name.startsWith('panel:') && permission[name])

  const list = router.getRoutes()
    .filter((route) => route.meta.nav && permitted(route))
    .filter((route) => !granted.length || granted.includes('panel:' + route.path.slice(1)))
    .map(({ name, path, meta }) => ({
      ...meta.nav,
      name,
      path,
      keys: meta.nav.key ? ['G', meta.nav.key.toUpperCase()] : null,
      label: meta.nav.label ? gettext.$gettext(meta.nav.label) : '',
      title: pluginLabel({ label: meta.title, i18n: meta.i18n })
    }))

  // static paths have the same rank, so the routes are kept in the order they are added for equal weights
  return byPosition(list)
}

watch(
  () => gettext.translations,
  () => title(router.currentRoute.value)
)

export default router
