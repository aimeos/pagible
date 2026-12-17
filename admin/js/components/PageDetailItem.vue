/** @license MIT, https://opensource.org/license/mit */

<script>
import PageAccess from './PageAccess.vue'
import PageLink from './PageLink.vue'
import PageDetailItemProps from './PageDetailItemProps.vue'
import PageDetailItemSection from './PageDetailItemSection.vue'
import { useUserStore } from '../stores'
import { invalid } from '../utils'

export default {
  components: {
    PageAccess,
    PageLink,
    PageDetailItemProps,
    PageDetailItemSection
  },

  props: {
    item: { type: Object, required: true },
    // changed sections of the page
    dirty: { type: Object, default: () => ({}) },
    // the details form is invalid
    invalid: { type: Boolean, default: false }
  },

  emits: ['patch', 'update:access', 'update:aside', 'error'],

  data: () => ({
    tab: 'details'
  }),

  setup() {
    return { user: useUserStore() }
  },

  computed: {
    // invalid sections derived from the state of their entries
    errors() {
      return {
        details: this.invalid,
        meta: invalid(this.item.meta),
        config: invalid(this.item.config)
      }
    }
  },

  methods: {
    async showError() {
      const tab = ['details', 'meta', 'config'].find((key) => this.errors[key])

      if (!tab) {
        return
      }

      this.tab = tab
      this.$emit('update:aside', tab === 'details' ? 'meta' : 'count')

      // the details are a plain form, only the sections need to open the failed panel
      await this.$nextTick()
      // refs of the sections rendered by v-for are arrays
      await [this.$refs[tab]].flat()[0]?.showError?.()
    }
  }
}
</script>

<template>
  <v-container>
    <v-sheet class="box scroll">
      <v-tabs class="subtabs" v-model="tab" align-tabs="center">
        <v-tab
          v-for="[value, label, aside] in [['details', $gettext('Detail'), 'meta'], ['meta', $gettext('Meta'), 'count'], ['config', $gettext('Config'), 'count']]"
          :key="value"
          :value="value"
          :class="{ changed: dirty[value], error: errors[value] }"
          @click="$emit('update:aside', aside)"
        >
          {{ label }}
        </v-tab>
        <v-tab
          v-if="user.can('page:access')"
          value="access"
          @click="$emit('update:aside', 'count')"
        >
          {{ $gettext('Access') }}
        </v-tab>
      </v-tabs>

      <v-window v-model="tab" :touch="false">
        <v-window-item value="details">
          <PageDetailItemProps
            ref="details"
            :item="item"
            @patch="$emit('patch', $event, 'details')"
            @error="$emit('error', $event)"
          />
        </v-window-item>

        <v-window-item v-for="section in ['meta', 'config']" :key="section" :value="section">
          <PageDetailItemSection
            :ref="section"
            :section="section"
            :permission="section === 'config' ? 'page:config' : null"
            :item="item"
            @patch="$emit('patch', $event, section)"
          />
        </v-window-item>

        <v-window-item
          v-if="user.can('page:access')"
          value="access"
        >
          <PageAccess
            :ids="[item.id]"
            :access="item.access"
            :descendants="item.has || 0"
            @applied="$emit('update:access', $event)"
          />

          <!-- access links are only useful for restricted pages -->
          <PageLink
            v-if="Array.isArray(item.access)"
            :id="item.id"
            :lang="item.lang || null"
            :descendants="item.has || 0"
          />
        </v-window-item>
      </v-window>
    </v-sheet>
  </v-container>
</template>
