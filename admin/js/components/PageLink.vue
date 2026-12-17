/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { mdiContentCopy } from '@mdi/js'
import { copyText } from '../clipboard'
import { confirm, dialogOwner } from '../modal'
import { useMessageStore, useUserStore } from '../stores'

const ADD_PAGE_LINK = gql`
  mutation ($id: ID!, $lang: String, $descendants: Boolean, $days: Int) {
    addPageLink(id: $id, lang: $lang, descendants: $descendants, days: $days)
  }
`

const REVOKE_PAGE_LINKS = gql`
  mutation {
    revokePageLinks
  }
`

const DAYS = 7 // default lifetime shown, the server limits it to the configured maximum

/**
 * Creates temporary links granting visitors without account access to a restricted page
 */
export default {
  props: {
    id: { type: String, required: true },
    lang: { type: String, default: null },
    descendants: { type: Number, default: 0 }
  },

  mixins: [dialogOwner],

  setup() {
    return { confirm, copyText, messages: useMessageStore(), user: useUserStore(), mdiContentCopy, DAYS }
  },

  data() {
    return {
      days: '',
      recursive: false,
      creating: false,
      revoking: false,
      url: ''
    }
  },

  computed: {
    valid() {
      // empty uses the default lifetime of the server
      return this.days === '' || (Number.isInteger(Number(this.days)) && Number(this.days) >= 1)
    }
  },

  methods: {
    async create() {
      if (!this.user.can('page:access')) return this.messages.denied()
      if (!this.valid || this.creating) return

      this.creating = true

      try {
        const response = await this.$apollo.mutate({
          mutation: ADD_PAGE_LINK,
          variables: {
            id: this.id,
            lang: this.lang,
            descendants: this.recursive && this.descendants > 0,
            days: this.days === '' ? null : Number(this.days)
          }
        })

        this.url = response.data.addPageLink
      } catch (error) {
        this.messages.error(this.$gettext('Error creating access link'), error, [this.id])
      } finally {
        this.creating = false
      }
    },

    async revoke() {
      if (!this.user.can('page:access')) return this.messages.denied()
      if (this.revoking) return

      const confirmed = await this.confirm.ask(
        this.$gettext('Revoke all links'),
        this.$gettext('All access links of the site will stop working, including the ones visitors already opened. Do you want to continue?')
      )

      if (!confirmed) return

      this.revoking = true

      try {
        await this.$apollo.mutate({ mutation: REVOKE_PAGE_LINKS })

        this.url = ''
        this.messages.add(this.$gettext('All access links have been revoked'), 'success')
      } catch (error) {
        this.messages.error(this.$gettext('Error revoking access links'), error)
      } finally {
        this.revoking = false
      }
    }
  },

  watch: {
    id() {
      this.url = ''
      this.recursive = false
    },

    lang() {
      this.url = ''
    }
  }
}
</script>

<template>
  <v-container class="page-link">
    <p class="hint">
      {{ $gettext('Share links grant visitors without an account access to this page until the link expires') }}
    </p>

    <div class="options">
      <v-text-field
        v-model="days"
        :label="$gettext('Valid for days')"
        :disabled="creating"
        :error="!valid"
        :placeholder="String(DAYS)"
        persistent-placeholder
        class="days"
        type="number"
        min="1"
        variant="underlined"
      />

      <v-switch
        v-if="descendants > 0"
        v-model="recursive"
        :label="$gettext('Include sub-pages')"
        :disabled="creating"
        class="recursive"
        color="primary"
        hide-details
      />
    </div>

    <v-text-field
      v-if="url"
      :model-value="url"
      :label="$gettext('Access link')"
      class="link-url"
      variant="underlined"
      readonly
      @focus="$event.target.select()"
    >
      <template #append-inner>
        <v-btn
          :icon="mdiContentCopy"
          :aria-label="$pgettext('clipboard', 'Copy')"
          class="btn-copy-link"
          variant="text"
          size="small"
          @click="copyText(url)"
        />
      </template>
    </v-text-field>

    <div class="actions">
      <v-btn
        class="btn-revoke-links"
        variant="text"
        color="error"
        :loading="revoking"
        :disabled="creating"
        @click="revoke"
        >{{ $gettext('Revoke all links') }}</v-btn
      >
      <v-btn
        class="btn-create-link"
        variant="tonal"
        color="primary"
        :loading="creating"
        :disabled="!valid || revoking"
        @click="create"
        >{{ $gettext('Create link') }}</v-btn
      >
    </div>
  </v-container>
</template>

<style scoped>
.hint {
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 8px;
}

.options {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
}

.days {
  flex: 0 0 160px;
}

.actions {
  display: flex;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 16px;
}
</style>
