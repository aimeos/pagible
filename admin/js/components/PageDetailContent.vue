/** @license MIT, https://opensource.org/license/mit */

<script>
import PageDetailContentList from './PageDetailContentList.vue'
import { useSchemaStore } from '../stores'
import { markRaw } from 'vue'

export default {
  components: {
    PageDetailContentList
  },

  props: {
    item: { type: Object, required: true },
    changed: { type: Object, default: null },
    // unsaved sections of the page, "content:<section>" for the changed lists of the content sections
    dirty: { type: Object, default: () => ({}) }
  },

  emits: ['update:content'],

  data: () => ({
    tab: 'default'
  }),

  setup() {
    return { schemas: useSchemaStore() }
  },

  computed: {
    // changed and invalid sections derived from the state of their entries
    groups() {
      const groups = { changed: {}, error: {} }

      for (const el of this.item.content || []) {
        const name = el.group || 'main'

        if (el._changed) groups.changed[name] = true
        if (el._error) groups.error[name] = true
      }

      return groups
    },

    names() {
      const type = this.item.type || 'page'
      const theme = this.item.theme || 'cms'

      return this.schemas.themes[theme]?.types?.[type]?.sections || ['main']
    },

    sections() {
      if (this.names.length <= 1) {
        return {}
      }

      const sections = Object.fromEntries(this.names.map((name) => [name, []]))

      for (const item of this.item.content || []) {
        (sections[item.group || 'main'] ||= []).push(item)
      }

      return markRaw(sections)
    }
  },

  methods: {
    // the page marks the section whose list has been changed
    contentUpdated(section, list) {
      this.$emit('update:content', Object.values({ ...this.sections, [section]: list }).flat(), section)
    },

    async showError() {
      const section = Object.keys(this.groups.error)[0]

      if (!section) {
        return
      }

      if (Array.isArray(this.$refs.content)) {
        this.tab = section
        await this.$nextTick()
        await this.$refs.content.find((ref) => ref.section === section)?.showError()
      } else {
        await this.$refs.content?.showError()
      }
    }
  }
}
</script>

<template>
  <v-container>
    <v-sheet class="box scroll">
      <div v-if="names.length > 1">
        <v-tabs class="subtabs" v-model="tab" align-tabs="center">
          <v-tab
            v-for="(list, section) in sections"
            :key="section"
            :class="{
              changed: dirty['content:' + section] || groups.changed[section],
              error: groups.error[section]
            }"
            :value="section"
            >{{ $pgettext('cs', section) }}</v-tab
          >
        </v-tabs>

        <v-window v-model="tab" :touch="false">
          <v-window-item v-for="(list, section) in sections" :key="section" :value="section">
            <PageDetailContentList
              ref="content"
              :section="section"
              :item="item"
              :changed="changed"
              :content="list"
              @update:content="contentUpdated(section, $event)"
            />
          </v-window-item>
        </v-window>
      </div>
      <div v-else>
        <div class="subtabs"></div>

        <PageDetailContentList
          ref="content"
          :item="item"
          :changed="changed"
          :content="item.content || []"
          @update:content="$emit('update:content', $event)"
        />
      </div>
    </v-sheet>
  </v-container>
</template>

<style scoped>
.subtabs {
  margin-bottom: 16px;
}
</style>
