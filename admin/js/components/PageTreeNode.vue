/** @license MIT, https://opensource.org/license/mit */

<script>
import {
  mdiClockOutline,
  mdiDeleteRestore,
  mdiEyeOffOutline,
  mdiLock,
  mdiMenuRight,
  mdiPlus,
  mdiSync,
  mdiTranslate
} from '@mdi/js'
import LoadingSpinner from './LoadingSpinner.vue'
import { useTranslationStore, useUserStore } from '../stores'
import { pageUrl } from '../urls'
import { scheduled } from '../utils'

const MAX_TO_LENGTH = 50 // characters of redirect targets shown in the list

// Row of a page in the page tree or list rendered by the he-tree node slot, the menu of the
// page actions is passed by the "actions" slot
export default {
  components: { LoadingSpinner },

  props: {
    node: { type: Object, required: true },
    stat: { type: Object, required: true },
    lang: { type: String, default: null },
    embed: { type: Boolean, default: false },
    // the page has no variant in the current language and the source variant is shown
    missing: { type: Boolean, default: false },
    // the variant needs an update because its source changed since it was translated
    stale: { type: Boolean, default: false },
    // the variant in the current language is being created
    pending: { type: Boolean, default: false }
  },

  // "create" adds the variant in the current language, "keep" restores the trashed one,
  // "check" toggles the selection of the page
  emits: ['check', 'create', 'keep', 'select', 'toggle'],

  setup() {
    return {
      translationStore: useTranslationStore(),
      user: useUserStore(),
      pageUrl,
      MAX_TO_LENGTH,
      mdiClockOutline,
      mdiDeleteRestore,
      mdiEyeOffOutline,
      mdiLock,
      mdiMenuRight,
      mdiPlus,
      mdiSync,
      mdiTranslate
    }
  },

  methods: {
    accessTitle(access) {
      if (!Array.isArray(access)) return this.$gettext('Restricted')

      return access.length
        ? this.$gettext('%{label}: %{value}', { label: this.$gettext('Access'), value: access.join(', ') })
        : this.$gettext('Authenticated users')
    },

    scheduled(item) {
      return scheduled(item, this.$gettext, this.$vuetify.locale.current)
    },

    title(item) {
      return [
        this.translationStore.has(item.id) && this.translatingLabel(item),
        item.publish_at && this.scheduled(item),
        item.theme && this.$gettext('%{label}: %{value}', { label: this.$gettext('Theme'), value: item.theme }),
        item.type && this.$gettext('%{label}: %{value}', { label: this.$gettext('Page type'), value: item.type }),
        item.tag && this.$gettext('%{label}: %{value}', { label: this.$gettext('Page tag'), value: item.tag }),
        item.cache && this.$gettext('%{label}: %{value}', {
          label: this.$gettext('Cache time'),
          value: this.$ngettext('%{num} minute', '%{num} minutes', item.cache, { num: item.cache })
        })
      ].filter(Boolean).join('\n')
    },

    // describes the running translations of the page, e.g. "Translating into DE, FR"
    translatingLabel(node) {
      const langs = this.translationStore.langsOf(node.id).map((code) => code.toUpperCase())
      return this.$gettext('Translating into %{langs}', { langs: langs.join(', ') })
    }
  }
}
</script>

<template>
  <div class="actions">
    <LoadingSpinner v-if="stat.loading" />
    <v-btn
      v-else
      @click="$emit('toggle')"
      @keydown.enter.prevent="$emit('toggle')"
      :icon="mdiMenuRight"
      :class="{ hidden: !node.has && !stat.children.length, open: stat.open }"
      :aria-expanded="String(!!stat.open)"
      class="btn-toggle"
      :title="$gettext('Toggle child nodes')"
      variant="text"
    />

    <v-checkbox-btn
      :model-value="stat._checked"
      @update:model-value="$emit('check')"
      :class="{ draft: !node.published }"
      :aria-label="$gettext('Select %{name}', { name: node.name || $gettext('New') })"
    />

    <span class="btn-actions">
      <slot name="actions" />
    </span>
  </div>
  <div
    class="item-content"
    :class="{
      'status-hidden': node.status == 2,
      'status-enabled': node.status == 1,
      'status-disabled': !node.status,
      trashed: node.deleted_at || node.variant_deleted_at,
      missing,
      cut: stat.cut
    }"
    :title="title(node)"
  >
    <a href="#" class="item-text" @click.prevent="$emit('select', node)">
      <div class="item-head">
        <span class="item-lang" v-if="node.lang">{{ node.lang }}</span>
        <v-icon
          v-if="stale"
          class="item-stale"
          :icon="mdiSync"
          :aria-label="$gettext('Needs update')"
          role="img"
          aria-hidden="false"
        />
        <v-icon
          v-if="translationStore.has(node.id)"
          class="item-translating"
          :icon="mdiTranslate"
          :aria-label="translatingLabel(node)"
          role="img"
          aria-hidden="false"
        />
        <v-icon
          v-if="node.publish_at"
          class="publish-at"
          :icon="mdiClockOutline"
          :aria-label="scheduled(node)"
          role="img"
          aria-hidden="false"
        />
        <v-icon
          v-if="node.restricted"
          class="item-access"
          :icon="mdiLock"
          :title="accessTitle(node.access)"
          :aria-label="accessTitle(node.access)"
          role="img"
          aria-hidden="false"
        />
        <v-icon
          v-if="node.status > 1"
          class="item-status"
          :icon="mdiEyeOffOutline"
          :aria-label="$gettext('Hidden in navigation')"
          role="img"
          aria-hidden="false"
        />
        <span class="item-title">{{ node.name || $gettext('New') }}</span>
      </div>
      <div v-if="node.title" class="item-subtitle">{{ node.title }}</div>
    </a>
    <a
      v-if="!missing"
      class="item-aux"
      :href="pageUrl(node)"
      target="_blank"
      rel="noopener noreferrer"
      draggable="false"
    >
      <div class="item-domain">{{ node.domain }}</div>
      <span class="item-path item-subtitle">{{ '/' + (node.path || '') }}</span>
      <span v-if="node.to" class="item-to item-subtitle">
        ➔ {{ node.to.substring(0, MAX_TO_LENGTH) + (node.to.length > MAX_TO_LENGTH ? '...' : '') }}</span
      >
    </a>
    <!-- restores the trashed variant in the current language or creates it -->
    <div
      v-else-if="!node.deleted_at && !embed && user.canLang(node.variant_trashed ? 'variant:keep' : 'variant:add', lang)"
      class="item-create"
    >
      <v-btn
        @click="$emit(node.variant_trashed ? 'keep' : 'create')"
        :prepend-icon="node.variant_trashed ? mdiDeleteRestore : mdiPlus"
        :class="node.variant_trashed ? 'btn-keep-lang' : 'btn-create-lang'"
        :loading="pending"
        :disabled="pending"
        variant="tonal"
        size="small"
      >
        {{ node.variant_trashed ? $gettext('Restore') : $gettext('Create') }}
      </v-btn>
    </div>
  </div>
</template>

<style scoped>
.item-translating {
  animation: item-translating 1.6s ease-in-out infinite;
  color: rgb(var(--v-theme-primary));
}

@keyframes item-translating {
  50% {
    opacity: 0.35;
  }
}

@media (prefers-reduced-motion: reduce) {
  .item-translating {
    animation: none;
  }
}

.btn-toggle :deep(.v-icon) {
  transition: transform 0.2s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.btn-toggle.open :deep(.v-icon) {
  transform: rotate(90deg);
}

.v-locale--is-rtl .btn-toggle.open :deep(.v-icon) {
  transform: scaleX(-1) rotate(90deg);
}

.spinner {
  transform: rotate(90deg);
  padding: 14px;
  height: 48px;
  width: 48px;
}

.item-content {
  flex-wrap: wrap;
  flex-direction: column;
  justify-content: start;
}

.item-content.cut {
  opacity: 0.7;
}

.item-content.missing .item-text {
  opacity: 0.5;
}

.item-create {
  padding-inline-start: 8px;
  margin-inline-start: auto;
  align-self: center;
}

.item-text {
  color: rgba(var(--v-theme-on-surface), var(--v-high-emphasis-opacity));
  outline: none;
}

.item-text:not(:focus) {
  text-decoration: none;
}

.item-domain,
.item-to {
  text-overflow: ellipsis;
  overflow: hidden;
}

.status-disabled .item-title {
  text-decoration: line-through;
}

.item-aux {
  min-height: 3rem;
  min-width: 3rem;
  text-align: end;
  flex: auto;
}

@media (min-width: 360px) {
  .item-content {
    flex-direction: row;
  }
}
</style>
