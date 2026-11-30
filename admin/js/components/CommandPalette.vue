/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import CmsDialog from './Dialog.vue'
import { commands } from '../commands'
import { panels } from '../routes'
import { available, execute, shortcuts } from '../shortcuts'
import { useUserStore } from '../stores'
import { safeParse } from '../json'
import { composing, debounce, INPUT_DELAY, latest } from '../utils'
import { mdiFileDocumentOutline, mdiFileImageOutline, mdiPuzzleOutline, mdiShareVariant } from '@mdi/js'

const LIMIT = 5
// minimum number of characters before searching
const MIN_TERM_LENGTH = 2

// searchable content types, their extra queried fields, icon and the additional info shown for each result
const TYPES = {
  page: { fields: 'title path', icon: mdiFileDocumentOutline, info: (data) => (data.path ? '/' + data.path : '') },
  file: { fields: 'mime', icon: mdiFileImageOutline, info: (data) => data.mime || '' },
  element: { fields: 'type', icon: mdiShareVariant, info: (data) => data.type || '' }
}

const SEARCH = gql`
  query ($term: String!, $limit: Int!, $page: Boolean!, $file: Boolean!, $element: Boolean!) {
    ${Object.entries(TYPES).map(([type, { fields }]) => `${type}s(filter: { any: $term }, first: $limit) @include(if: $${type}) {
      data { id lang name ${fields} latest { id data } }
    }`).join('\n')}
  }
`

const empty = () => ({ page: [], file: [], element: [] })

export default {
  components: {
    CmsDialog
  },

  data: () => ({
    active: 0,
    failed: false,
    found: empty(),
    searching: false,
    term: ''
  }),

  setup() {
    return { shortcuts, user: useUserStore() }
  },

  created() {
    // only the results of the latest search are shown
    this.latest = latest()
    // searches after the last key stroke only
    this.debouncedSearch = debounce(this.search, INPUT_DELAY)
    // last searched term, e.g. adding a space doesn't search again
    this.searched = null
  },

  beforeUnmount() {
    this.debouncedSearch.cancel()
    this.latest.cancel()
  },

  computed: {
    actions() {
      return Object.entries(commands)
        .filter(([name]) => name !== 'palette' && available(name))
        .map(([name, cmd]) => ({ id: name, icon: cmd.icon, label: cmd.label(), keys: cmd.keys, run: () => execute(name) }))
    },

    groups() {
      const words = this.term.toLocaleLowerCase().split(/\s+/).filter(Boolean)
      const match = (item) => words.every((word) => item.label.toLocaleLowerCase().includes(word))
      let idx = 0

      return [
        { title: this.$gettext('Actions'), items: this.actions.filter(match) },
        { title: this.$gettext('Go to'), items: this.panels.filter(match) },
        { title: this.$gettext('Pages'), items: this.found.page },
        { title: this.$gettext('Media'), items: this.found.file },
        { title: this.$gettext('Shared elements'), items: this.found.element }
      ]
        .filter((group) => group.items.length)
        .map((group) => ({ ...group, items: group.items.map((item) => ({ ...item, idx: idx++ })) }))
    },

    items() {
      return this.groups.flatMap((group) => group.items)
    },

    panels() {
      return panels().map((panel) => ({
        id: panel.name,
        icon: panel.icon || mdiPuzzleOutline,
        label: panel.title,
        keys: panel.keys,
        then: true,
        run: () => this.$router?.push({ name: panel.name })
      }))
    }
  },

  watch: {
    'shortcuts.palette'(open) {
      // keep the results while the palette fades out but don't search afterwards
      open ? this.reset() : this.debouncedSearch.cancel()
    },

    term(value) {
      const term = value.trim()

      if (term === this.searched) return

      this.active = 0

      if (term.length < MIN_TERM_LENGTH) {
        this.clear()
        return
      }

      this.searched = term
      // no "No results" message while waiting for the debounced search
      this.searching = true
      this.debouncedSearch(term)
    },

    items(list) {
      if (this.active >= list.length) {
        this.active = Math.max(list.length - 1, 0)
      }
    }
  },

  methods: {
    clear() {
      this.debouncedSearch.cancel()
      this.latest.cancel() // ignore running searches
      this.searched = null
      this.failed = false
      this.searching = false
      this.found = empty()
    },

    groupId(idx) {
      return `command-palette-group-${idx}`
    },

    keydown(ev) {
      const count = this.items.length

      switch (ev.key) {
        case 'ArrowDown':
          ev.preventDefault()
          this.move(count ? (this.active + 1) % count : 0)
          break
        case 'ArrowUp':
          ev.preventDefault()
          this.move(count ? (this.active - 1 + count) % count : 0)
          break
        case 'Enter':
          if (!composing(ev) && this.items[this.active]) {
            ev.preventDefault()
            this.select(this.items[this.active])
          }
          break
      }
    },

    move(idx) {
      this.active = idx
      this.$nextTick(() => {
        document.getElementById(this.optionId(idx))?.scrollIntoView?.({ block: 'nearest' })
      })
    },

    optionId(idx) {
      return `command-palette-option-${idx}`
    },

    reset() {
      this.clear()
      this.active = 0
      this.term = ''
    },

    result(type, entry) {
      const data = { ...entry, ...safeParse(entry.latest?.data) }
      const name = data.name || data.title || this.$gettext('New')

      return {
        id: `${type}:${entry.id}`,
        icon: TYPES[type].icon,
        label: data.lang ? this.$gettext('%{name} (%{lang})', { name, lang: data.lang }) : name,
        info: TYPES[type].info(data),
        run: () => this.$router?.push({ name: `${type}:detail`, params: { id: entry.id }, query: data.lang ? { lang: data.lang } : {} })
      }
    },

    search(term) {
      const types = Object.keys(TYPES)
      const allowed = Object.fromEntries(types.map((type) => [type, this.user.can(`${type}:view`)]))

      if (!Object.values(allowed).some(Boolean) || !this.$apollo) {
        this.searching = false
        return Promise.resolve()
      }

      this.failed = false
      this.searching = true

      return this.latest(this.$apollo.query({ query: SEARCH, variables: { term, limit: LIMIT, ...allowed }, fetchPolicy: 'no-cache' }))
        .then((result) => {
          this.found = Object.fromEntries(
            types.map((type) => [type, (result.data?.[type + 's']?.data || []).map((entry) => this.result(type, entry))])
          )
        })
        .catch((error) => {
          // the palette shows its own error message instead of a global one
          this.$log?.(`CommandPalette::search(): Error searching`, error)
          this.failed = true
          this.found = empty()
          this.searched = null // retried on the next input
        })
        .finally(() => {
          this.searching = false
        })
    },

    select(item) {
      shortcuts.palette = false
      // run after the palette has been closed so it doesn't get the focus back
      this.$nextTick(item.run)
    }
  }
}
</script>

<template>
  <CmsDialog
    :model-value="shortcuts.palette"
    @update:model-value="shortcuts.palette = $event"
    :title="$gettext('Commands')"
    :card-loading="searching"
    class="command-palette"
    padding="12px"
    max-width="640"
    top
  >
    <v-text-field
      v-model="term"
      @keydown="keydown"
      :placeholder="$gettext('Type a command or search pages, files and elements')"
      :aria-label="$gettext('Command or search term')"
      :aria-activedescendant="items.length ? optionId(active) : undefined"
      aria-controls="command-palette-list"
      aria-autocomplete="list"
      role="combobox"
      aria-expanded="true"
      class="palette-input"
      variant="outlined"
      density="comfortable"
      hide-details
      autofocus
    />

    <div id="command-palette-list" class="palette-list" role="listbox" :aria-label="$gettext('Commands')">
      <div v-for="(group, gidx) in groups" :key="group.title" role="group" :aria-labelledby="groupId(gidx)">
        <div :id="groupId(gidx)" class="palette-group">{{ group.title }}</div>
        <div
          v-for="item in group.items"
          :key="item.id"
          :id="optionId(item.idx)"
          :class="{ active: item.idx === active }"
          :aria-selected="item.idx === active"
          @click="select(item)"
          @mousemove="active = item.idx"
          class="palette-item"
          role="option"
        >
          <v-icon :icon="item.icon" class="icon" size="small" />
          <span class="palette-label">{{ item.label }}</span>
          <span v-if="item.info" class="info">{{ item.info }}</span>
          <span v-if="item.keys" class="keys" aria-hidden="true">
            <template v-for="(key, idx) in item.keys" :key="idx">
              <span v-if="idx && item.then" class="sep">{{ $gettext('then') }}</span>
              <span v-else-if="idx" class="sep">+</span>
              <kbd>{{ key }}</kbd>
            </template>
          </span>
        </div>
      </div>

      <p v-if="failed" class="palette-error" role="alert">{{ $gettext('Search failed, please try again') }}</p>
      <p v-else-if="!items.length && !searching" class="palette-empty">{{ $gettext('No results') }}</p>
    </div>
  </CmsDialog>
</template>

<style scoped>
.palette-list {
  margin-top: 8px;
  max-height: 60vh;
  overflow-y: auto;
}

.palette-group {
  padding: 12px 8px 4px;
  font-size: 0.75rem;
  font-weight: 500;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  opacity: var(--v-medium-emphasis-opacity);
}

.palette-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px;
  border-radius: 6px;
  cursor: pointer;
}

.palette-item.active {
  background: rgba(var(--v-theme-primary), 0.12);
}

.palette-item .palette-label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.palette-item .info {
  overflow: hidden;
  font-size: 0.8125rem;
  opacity: var(--v-medium-emphasis-opacity);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.palette-item .keys {
  flex-shrink: 0;
  margin-inline-start: auto;
  white-space: nowrap;
}

.palette-item .sep {
  margin: 0 4px;
  font-size: 0.75rem;
  opacity: var(--v-medium-emphasis-opacity);
}

.palette-item kbd {
  min-width: 1.5em;
  margin-inline-start: 2px;
  padding: 0 5px;
  font-size: 0.75rem;
}

.palette-empty {
  padding: 16px 8px;
  opacity: var(--v-medium-emphasis-opacity);
}

.palette-error {
  padding: 16px 8px;
  color: rgb(var(--v-theme-error));
}
</style>
