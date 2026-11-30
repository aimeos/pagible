/** @license MIT, https://opensource.org/license/mit */

<script>
import {
  mdiLock,
  mdiViewGridOutline
} from '@mdi/js'
import FileTypeIcon from './FileTypeIcon.vue'
import FileUploadButtons from './FileUploadButtons.vue'
import ListActions from './ListActions.vue'
import ListHeader from './ListHeader.vue'
import ListItemContent from './ListItemContent.vue'
import ListStatus from './ListStatus.vue'
import { addFile, FILE_FIELDS, FILE_LIST_FIELDS, normalizeFile, previewUrl } from '../files'
import { flatList, listQuery, SORT_BASE, useList, versionMeta } from '../lists'
import { useLanguageStore } from '../stores'
import { filesrcset } from '../urls'
import { fileTranslateBatch } from '../filetranslatebatch'

const FETCH_FILES = listQuery('file', FILE_LIST_FIELDS, FILE_FIELDS)

const SORT_OPTIONS = Object.freeze([
  ...SORT_BASE,
  { column: 'MIME', order: 'ASC', label: 'MIME' },
  { column: 'LANG', order: 'ASC', label: 'Language' },
  { column: 'EDITOR', order: 'ASC', label: 'Editor' },
  { column: 'BYVERSIONS_COUNT', order: 'ASC', label: 'Usage' }
])

export default {
  extends: flatList,

  components: {
    ListActions,
    FileTypeIcon,
    FileUploadButtons,
    ListHeader,
    ListItemContent,
    ListStatus
  },

  mixins: [fileTranslateBatch],

  props: {
    grid: { type: Boolean, default: false }
  },

  data() {
    return {
      vgrid: this.settings.getData('file', 'grid') ?? this.grid
    }
  },

  setup() {
    return {
      ...useList('file', FETCH_FILES, (vm) => vm.upload('public')),
      languages: useLanguageStore(),
      mdiViewGridOutline,
      mdiLock,
      sortOptions: SORT_OPTIONS,
      filesrcset,
      previewUrl
    }
  },

  methods: {
    add(ev, disk = 'public') {
      if (this.embed || !this.user.canAdd('file:add') || (disk === 'private' && !this.user.can('file:relocate'))) {
        return this.messages.denied()
      }

      const files = [...(ev.target.files || [])]

      // allows selecting the same files again, e.g. after a failed upload
      ev.target.value = ''

      if (!files.length) {
        return
      }

      return Promise.all(
        files.map((file) =>
          addFile({ disk, file }).then((item) => {
            if (!item) {
              return
            }

            const data = { ...item, published: true }

            this.items.unshift(data)

            if (files.length === 1) {
              this.$emit('select', data)
            }

            return data
          })
        )
      )
    },

    hydrate(entry) {
      return Object.assign(normalizeFile(entry), {
        disk: entry.disk,
        ...versionMeta(entry),
        usage: entry.byversions_count
      })
    },

    upload(disk) {
      this.$refs[disk === 'private' ? 'uploadPrivate' : 'upload']?.click()
    }
  },

  watch: {
    vgrid(val) {
      this.settings.saveData('file', 'grid', val)
    }
  }
}
</script>

<template>
  <ListHeader
    ref="search"
    v-model:term="term"
    v-model:sort="sort"
    @toggle="toggle()"
    @reload="reload()"
    v-bind="headerProps"
    :title="$gettext('Reload files')"
  >
    <template #add>
      <template v-if="!embed && user.canAdd('file:add')">
        <input @change="add($event, 'public')" ref="upload" type="file" multiple hidden />
        <input @change="add($event, 'private')" ref="uploadPrivate" type="file" multiple hidden />
        <FileUploadButtons :disabled="loading" @upload="upload" />
      </template>
    </template>

    <template #layout>
      <!-- one button keeps the focus when switching the view -->
      <v-btn
        @click="vgrid = !vgrid"
        :aria-pressed="String(vgrid)"
        :title="$gettext('Grid view')"
        :icon="mdiViewGridOutline"
        :active="vgrid"
        class="btn-grid"
        variant="text"
      />
    </template>
  </ListHeader>

  <v-list
    class="items"
    :class="{ grid: vgrid, list: !vgrid }"
    @keydown="listKey"
  >
    <v-list-item v-for="item in items" :key="item.id" :data-id="item.id">
      <v-checkbox-btn
        :model-value="checked.has(item.id)"
        @update:model-value="toggleCheck(item)"
        :aria-label="$gettext('Select %{name}', { name: item.name || $gettext('New') })"
        :class="{ draft: !item.published }"
        class="item-check"
      />

      <ListActions
        :actions="actions"
        :item="item"
        :location="vgrid ? 'start' : 'end center'"
        activator-class="btn-actions item-menu"
      />

      <a
        href="#"
        class="item-usage"
        :class="{ notused: !item.usage }"
        @click.prevent="$emit('select', item)"
        :title="title(item)"
        :aria-label="
          $ngettext('%{name}: used %{num} time', '%{name}: used %{num} times', item.usage || 0, {
            name: item.name || $gettext('New'),
            num: item.usage || 0
          })
        "
      >
        {{ item.usage || 0 }}
      </a>

      <div
        class="item-preview"
        role="button"
        tabindex="0"
        @click="$emit('select', item)"
        @keydown.enter.prevent="$emit('select', item)"
        @keydown.space.prevent="$emit('select', item)"
        :title="title(item)"
      >
        <v-img
          v-if="item.mime?.startsWith('image/') || (item.mime?.startsWith('video/') && Object.values(item.previews || {}).length)"
          :src="previewUrl(item)"
          :srcset="filesrcset(item)"
          :title="item.name"
          :alt="item.name"
          class="checkered"
        ></v-img>

        <FileTypeIcon v-else :mime="item.mime" />
      </div>

      <ListItemContent :item="item" :title="title(item)" @select="$emit('select', $event)">
        <template #head>
          <v-icon
            v-if="item.disk === 'private'"
            class="item-access"
            :icon="mdiLock"
            :title="$gettext('Protect access')"
            :aria-label="$gettext('Protect access')"
            role="img"
            aria-hidden="false"
          />
        </template>
        <div class="item-mime item-subtitle">{{ item.mime }}</div>
      </ListItemContent>
    </v-list-item>
  </v-list>

  <ListStatus v-bind="statusProps" @reset="resetFilter()" />

  <v-pagination v-if="last > 1" v-model="page" :length="last"></v-pagination>

  <FileUploadButtons v-if="!embed && user.canAdd('file:add')" :disabled="loading" class="btn-group" @upload="upload" />
</template>

<style scoped>
.items {
  margin: 0;
}

a.item-usage {
  color: inherit;
  text-decoration: none;
}

.items .item-usage {
  text-align: center;
  display: block;
}

.items .item-usage.notused {
  color: rgb(var(--v-theme-error));
}

.items.list .item-usage {
  width: 2rem;
}

.items.list .item-preview {
  justify-content: center;
  align-items: center;
  cursor: pointer;
  display: flex;
  margin: 0 8px;
  height: 48px;
  min-width: 72px;
  max-width: 72px;
}

.items.list .item-preview svg {
  max-height: 100%;
}

.items.list .item-preview .v-img {
  height: 48px;
  width: 72px;
}

.items.list :deep(.item-aux) {
  display: none;
}

@media (min-width: 480px) {
  .items.list :deep(.item-aux) {
    display: block;
  }
}

.items.grid {
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  display: grid;
  gap: 8px;
}

.items.grid .v-list-item {
  grid-template-rows: max-content;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  content-visibility: auto;
  contain-intrinsic-size: auto 260px;
}

.items.grid .v-list-item .item-check,
.items.grid .v-list-item :deep(.item-menu) {
  position: absolute;
  display: block;
  z-index: 2;
  top: 0;
}

.items.grid .v-list-item .item-check {
  inset-inline-start: 0;
}

.items.grid .item-usage {
  margin-top: 8px;
}

.items.grid .v-list-item :deep(.item-menu) {
  background: rgba(var(--v-theme-surface-variant), 0.8);
  color: rgb(var(--v-theme-on-surface-variant));
  border-radius: 50%;
  inset-inline-end: 0;
}

.items.grid .item-preview {
  display: flex;
  height: 160px;
  z-index: 1;
}

.items.grid .item-preview .v-img {
  display: block;
}

.items.grid .item-content {
  display: none;
}
</style>
