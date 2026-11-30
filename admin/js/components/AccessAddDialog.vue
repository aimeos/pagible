/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { invalidateList } from '../graphql'
import { useMessageStore, useUserStore } from '../stores'
import { composing } from '../utils'
import CmsDialog from './Dialog.vue'

const MAX_LENGTH = 100 // maximum length of an access value

const ADD_ACCESS = gql`
  mutation ($value: String!) {
    addAccess(value: $value)
  }
`

export default {
  components: { CmsDialog },

  props: {
    // existing access values which can't be added again
    items: { type: Array, default: () => [] }
  },

  // opened by ask(), "close" passes the access values after adding or false if dismissed
  emits: ['close'],

  setup() {
    return { composing, messages: useMessageStore(), user: useUserStore(), MAX_LENGTH }
  },

  data() {
    return {
      error: '',
      // running request, passed when dismissing the dialog so the added value is shown nevertheless
      pending: null,
      value: ''
    }
  },

  computed: {
    disabled() {
      const value = this.value.trim()
      return !!this.pending || !value || value.length > MAX_LENGTH || this.items.includes(value)
    }
  },

  methods: {
    // the dialog stays open with the error message if adding fails
    async add() {
      if (!this.user.can('access:add')) return this.messages.denied()
      if (this.disabled) return

      this.error = ''

      const request = this.$apollo.mutate({
        mutation: ADD_ACCESS,
        variables: { value: this.value.trim() }
      }).then((response) => {
        invalidateList('access') // cached access lists, e.g. of the page access autocomplete
        return response.data.addAccess
      })

      this.pending = request.catch(() => false)

      try {
        this.$emit('close', await request)
      } catch (error) {
        this.error = this.$gettext('Error adding access value')
        this.messages.error(this.error, error)
      } finally {
        this.pending = null
      }
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Add access value')"
    @update:model-value="!$event && $emit('close', pending || false)"
    max-width="480"
  >
    <v-text-field
      v-model="value"
      :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Access value'), hint: $gettext('Role name which can be assigned to pages and users') })"
      :error-messages="error"
      :maxlength="MAX_LENGTH"
      class="access-value"
      counter
      autofocus
      @update:model-value="error = ''"
      @keydown.enter="composing($event) || add()"
    />

    <template #actions="{ close }">
      <v-btn @click="close" variant="text">{{ $gettext('Cancel') }}</v-btn>
      <v-btn
        @click="add()"
        :disabled="disabled"
        :loading="!!pending"
        class="btn-add-value"
        color="primary"
        variant="tonal"
      >
        {{ $gettext('Add') }}
      </v-btn>
    </template>
  </CmsDialog>
</template>
