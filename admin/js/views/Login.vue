/** @license MIT, https://opensource.org/license/mit */

<script>
import { isNavigationFailure, NavigationFailureType } from 'vue-router'
import router, { panels } from '../routes'
import { urllogin } from '../config'
import { connectionError, loginError, unreachable } from '../graphql'
import { useSessionStore } from '../stores'
import { loginUrl } from '../urls'
import { browser } from '../utils'
import { mdiAlertOctagon } from '@mdi/js'
import PasswordField from '../components/PasswordField.vue'

// Stops redirecting to the single sign-on page if it didn't sign in the user within that time
const SSO_RETRY = 60000

export default {
  components: {
    PasswordField
  },

  props: {
    // Login page of the application if users don't sign in with a password (cms.admin.login)
    urllogin: { type: String, default: urllogin }
  },

  data: () => ({
    creds: {
      email: '',
      password: ''
    },
    autofilled: false,
    error: null,
    loading: false,
    login: false
  }),

  setup() {
    const session = useSessionStore()

    return { session, mdiAlertOctagon }
  },

  computed: {
    // enables the login button without validating the fields on every keystroke
    valid() {
      return [
        ...this.emailRules.map((rule) => rule(this.creds.email)),
        ...this.passwordRules.map((rule) => rule(this.creds.password))
      ].every((result) => result === true)
    }
  },

  mounted() {
    this.$el.addEventListener('animationstart', this.detectAutofill)
  },

  beforeUnmount() {
    // the session check may finish after the view has been left
    this.destroyed = true
    this.$el.removeEventListener('animationstart', this.detectAutofill)
  },

  created() {
    this.emailRules = [
      (v) => !!v || this.$gettext('Field is required'),
      (v) => !!v.match(/.+@.+/) || this.$gettext('Invalid e-mail address')
    ]
    this.passwordRules = [(v) => !!v || this.$gettext('Field is required')]

    const config = window.__APP_CONFIG__ || {}

    // For pre-filled demo login
    this.creds.email = config.email ?? ''
    this.creds.password = config.password ?? ''

    this.session
      .isAuthenticated()
      .catch((error) => {
        // server errors are shown when signing in, being offline is reported right away
        if (unreachable(error)) {
          this.error = connectionError()
          return null
        }
        return false
      })
      .then((result) => {
        if (this.destroyed) {
          return
        }

        if (result) {
          // signed in without any permitted view, single sign-on wouldn't change that
          this.login = !this.open()
          return
        }

        // the single sign-on page can't be reached while offline either
        if (this.urllogin && result !== null) {
          return this.sso(true)
        }

        this.login = true
      })
  },

  methods: {
    detectAutofill(e) {
      if (e.animationName === 'autofill-detect') {
        this.autofilled = true
      }
    },

    cmslogin() {
      if (this.loading) {
        return false
      }

      if (this.autofilled) {
        this.$el.querySelectorAll('input').forEach((input) => {
          if (input.matches('[autocomplete="username"]')) {
            this.creds.email = input.value
          } else if (input.matches('[autocomplete="current-password"]')) {
            this.creds.password = input.value
          }
        })
        this.autofilled = false
      }

      if (!this.creds.email || !this.creds.password) {
        return false
      }

      this.error = null
      this.loading = true

      this.session
        .login(this.creds.email, this.creds.password)
        .then(() => {
          if (!this.open()) {
            // don't keep a session without CMS access
            this.session.logout().catch(() => {})
          }
        })
        .catch((error) => {
          this.error = loginError(error)
        })
        .finally(() => {
          this.loading = false
        })
    },

    /**
     * Opens the requested view or the first item of the navigation
     *
     * @returns {Boolean} FALSE if the user can't access any view
     */
    open() {
      const first = panels()[0]?.path
      const url = this.session.urlintended

      if (!first) {
        this.error = this.$gettext('Not a CMS editor')
        return false
      }

      // only used once, the next login starts at the first item again
      this.session.urlintended = null

      router.replace(url || first).then((failure) => {
        // the route guard rejects requested views the user isn't permitted to access
        if (url && isNavigationFailure(failure, NavigationFailureType.aborted)) {
          return router.replace(first)
        }
      }).catch(() => {
        // e.g. the code of the view couldn't be loaded, keep the requested view for the next try
        this.session.urlintended = url
        this.error = connectionError()
        this.login = true
      })
      return true
    },

    /**
     * Redirects to the login page of the application for single sign-on
     *
     * Without a click, it's only done when the admin panel is opened, not after the user
     * logged out, and not again if the last redirect didn't sign in the user to avoid loops.
     *
     * @param {Boolean} auto TRUE if not requested by the user
     */
    sso(auto = false) {
      const now = Date.now()
      let last = 0

      try {
        last = parseInt(sessionStorage.getItem('cms-sso')) || 0
      } catch {
        // storage not available, e.g. in private mode
      }

      if (auto && (window.history.state?.back || now - last < SSO_RETRY)) {
        if (!window.history.state?.back) {
          this.error = this.$gettext('Login failed')
        }

        this.login = true
        return
      }

      try {
        sessionStorage.setItem('cms-sso', String(now))
      } catch {
        // storage not available, e.g. in private mode
      }

      const back = new URL(router.resolve(this.session.urlintended || '/').href, window.location.origin)
      browser.assign(loginUrl(this.urllogin, back.href))
    }
  }
}
</script>

<template>
  <v-form
    class="login"
    :class="{ show: login }"
    @submit.prevent="urllogin ? sso() : cmslogin()"
  >
    <v-card :loading="loading" :elevation="2" :class="{ error: error }">
      <template v-slot:title><h1>PagibleAI CMS</h1></template>

      <v-card-text>
        <template v-if="!urllogin">
          <v-text-field
            v-model="creds.email"
            :label="$gettext('E-Mail')"
            :rules="emailRules"
            autocomplete="username"
            variant="underlined"
            validate-on="blur"
            autofocus
          />
          <PasswordField
            v-model="creds.password"
            :rules="passwordRules"
            :placeholder="autofilled ? '********' : undefined"
            :persistent-placeholder="autofilled"
          />
        </template>
        <v-alert v-show="error" color="surface" border="start" border-color="error">
          <template v-slot:prepend>
            <v-icon color="error" :icon="mdiAlertOctagon" />
          </template>
          {{ $gettext('Error: %{msg}', { msg: error ?? '' }) }}
        </v-alert>
      </v-card-text>

      <v-card-actions>
        <v-btn v-if="urllogin" type="submit" variant="tonal">
          {{ $gettext('Sign in') }}
        </v-btn>
        <v-btn v-else type="submit" variant="tonal" :disabled="!valid && !autofilled" :loading="loading">
          {{ $gettext('Login') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-form>
</template>

<style>
/* unscoped: detectAutofill() checks the unhashed "autofill-detect" keyframe name and most rules style Vuetify internals */
.login {
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgb(var(--v-theme-background));
  height: 100vh;
  width: 100%;
}

.login .v-card {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  border-radius: 16px;
  box-shadow:
    0 24px 48px -16px rgba(var(--v-shadow-color), 0.6),
    0 0 64px -8px rgba(var(--v-theme-primary), 0.45);
  padding: 8px;
  width: 20rem;
  opacity: 0;
  transform: translateY(12px);
}

.login.show .v-card {
  opacity: 1;
  transform: none;
  transition: opacity 0.5s, transform 0.5s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.login .v-card-title {
  text-align: center;
}

.login .v-card-title h1 {
  font-size: 125%;
  margin-top: 0;
}

.login .v-card-actions {
  justify-content: center;
}

/* the button has no color, so it inherits the foreground color of the card */
.login .v-card-actions .v-btn--variant-tonal .v-btn__underlay {
  opacity: 0.16;
}

/* tonal buttons use the surface text color by default which is dark on the colored card */
.login .v-card.v-theme--light .v-card-actions .v-btn__content {
  color: rgb(var(--v-theme-on-primary-darken-1, var(--v-theme-on-primary)));
}

.login .v-card.v-theme--dark .v-card-actions .v-btn__content {
  color: rgb(var(--v-theme-on-primary));
}

/*
 * WCAG 2.2 AAA (7:1) for text on the colored card: the light card uses the darker primary
 * shade with its foreground color, labels and input text are fully opaque and the error
 * color of the fields is the foreground color of the card as no theme color contrasts enough.
 * It's also set on .v-field because Vuetify adds the theme class there too, resetting the color
 */
.login .v-card.v-theme--light {
  background: rgb(var(--v-theme-primary-darken-1, var(--v-theme-primary)));
  color: rgb(var(--v-theme-on-primary-darken-1, var(--v-theme-on-primary)));
}

.login .v-card .v-label,
.login .v-card .v-field__input {
  opacity: 1;
}

.login .v-card.v-theme--light .v-input,
.login .v-card.v-theme--light .v-field {
  --v-theme-error: var(--v-theme-on-primary-darken-1, var(--v-theme-on-primary));
}

.login .v-card.v-theme--dark .v-input,
.login .v-card.v-theme--dark .v-field {
  --v-theme-error: var(--v-theme-on-primary);
}

.login .error {
  animation: shake 0.82s cubic-bezier(0.36, 0.07, 0.19, 0.97) both;
  transform: translate3d(0, 0, 0);
}

@keyframes autofill-detect {
  from { opacity: 0.99; }
  to { opacity: 1; }
}

.login input:-webkit-autofill {
  animation: autofill-detect 0.1s;
}

@keyframes shake {
  10%,
  90% {
    transform: translate3d(-1px, 0, 0);
  }

  20%,
  80% {
    transform: translate3d(2px, 0, 0);
  }

  30%,
  50%,
  70% {
    transform: translate3d(-4px, 0, 0);
  }

  40%,
  60% {
    transform: translate3d(4px, 0, 0);
  }
}

@media (prefers-reduced-motion: reduce) {
  .login .error {
    animation: none;
  }
}
</style>
