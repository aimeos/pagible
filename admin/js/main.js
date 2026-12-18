/**
 * @license MIT, https://opensource.org/license/mit
 */

import { createPinia } from 'pinia'
import { createApp, defineAsyncComponent } from 'vue'
import { plugins } from './config'
import { fieldComponents } from './fieldtypes'
import visible from './directives/visible'
import apollo, { apolloClient } from './graphql'
import i18n from './i18n'
import logger from './log'
import { confirm } from './modal'
import router, { addPluginRoutes } from './routes'
import { connect } from './session'
import { useMessageStore, useUserStore } from './stores'
import { flushOnHide } from './stores/setting'
import { fileurl, pageUrl } from './urls'
import vuetify from './vuetify'
import App from './App.vue'

import 'vuetify/styles'
import './assets/base.css'

const app = createApp(App)
const pinia = createPinia()
let purify = null
let purifyLoading = null

app.directive('safe-svg', (el, binding) => {
  // unchanged values are rendered again until they were sanitized, e.g. after a failed load
  if (purify && el._svg === binding.value) return
  if (purify) {
    el.innerHTML = purify.sanitize(binding.value, {
      USE_PROFILES: { svg: true, svgFilters: true }
    })
    el._svg = binding.value
    return
  }
  if (!purifyLoading) {
    purifyLoading = import('dompurify').then(mod => {
      purify = mod.default
    }).catch(error => {
      // the next update tries to load it again, e.g. after a network error
      purifyLoading = null
      throw error
    })
  }
  purifyLoading.then(() => {
    el.innerHTML = purify.sanitize(binding.value, {
      USE_PROFILES: { svg: true, svgFilters: true }
    })
    el._svg = binding.value
  }).catch(error => {
    console.error('Loading DOMPurify failed', error)
  })
})
app.directive('visible', visible)


for (const name in fieldComponents) {
  app.component(name, defineAsyncComponent(fieldComponents[name]))
}

app
  .use(logger)
  .use(pinia)
  .use(i18n)

// Pinia is active now, so usePluginStore() is safe; the plugin routes must exist before the router is
// installed because that starts the initial navigation, else directly opened plugin URLs don't match
addPluginRoutes()

app
  .use(router)
  .use(vuetify)
  .use(apollo)

// Expose host services to plugin panels and sub-panels.
app.provide('apollo', apolloClient)
app.provide('can', (action) => useUserStore(pinia).can(action))
app.provide('confirm', confirm)
app.provide('fileUrl', fileurl)
app.provide('messages', useMessageStore(pinia))
app.provide('pageUrl', pageUrl)

connect()
flushOnHide()

const ready = []

// In dev the SPA is served by Vite, so the page never passes through Laravel's `web` middleware
// that starts a session and sets the XSRF-TOKEN cookie (production gets it from the /cmsadmin page
// load). Prime it with one GET through the dev proxy before mounting, so the first CSRF-protected
// POST (GraphQL or chat) carries a valid token. import.meta.env.DEV is statically false in builds,
// so this branch is stripped from production bundles.
if (import.meta.env.DEV) {
  ready.push(fetch('/cmsadmin', { credentials: 'include' }))
}

// Plugin panels and their child components use the host UI components, so they are registered globally before mounting
if (Object.keys(plugins.panels || {}).length || Object.keys(plugins.subpanels || {}).length) {
  ready.push(import('./plugin').then((mod) => app.use(mod.default)))
}

Promise.allSettled(ready).then(() => app.mount('#app'))
