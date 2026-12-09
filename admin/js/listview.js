/**
 * @license MIT, https://opensource.org/license/mit
 */

import {
  mdiAccount,
  mdiClockAlertOutline,
  mdiClockOutline,
  mdiDelete,
  mdiDeleteOff,
  mdiEye,
  mdiEyeOff,
  mdiEyeOffOutline,
  mdiFileTree,
  mdiFormatListBulletedSquare,
  mdiPencil,
  mdiPlaylistCheck,
  mdiPlusCircleOutline,
  mdiPublish,
  mdiRobotOutline,
  mdiSync,
  mdiTranslate
} from '@mdi/js'
import { languageFilter } from './options'
import { AI_EDITOR } from './pages'

/**
 * Definitions of the page, element and file list views, the methods are called with the view as "this":
 * - list: registered name of the list component
 * - defaults: default filter
 * - context: instructions for the AI assistant (not translated)
 * - texts(): title, label, AI info and optional send title
 * - aside(sections): filter sections, the shared ones are passed
 * - route(item): detail view route of the item
 */
export const LIST_VIEWS = {
  page: {
    list: 'PageListItems',
    defaults: { view: 'tree', trashed: 'WITHOUT', publish: null, status: null, editor: null, cache: null, translation: null },
    context:
      'The user is viewing the page tree. Focus on finding, creating and managing pages using the page tools unless the user explicitly asks for another task.',

    texts() {
      return {
        title: this.$gettext('Pages'),
        label: this.$gettext('Pages'),
        info: this.$gettext('AI can create a page and content based on your input and add it to the page tree'),
        send: this.$gettext('Generate page based on prompt')
      }
    },

    aside(aside) {
      return [
        {
          key: 'view',
          title: this.$gettext('view'),
          items: [
            { title: this.$gettext('Tree'), icon: mdiFileTree, value: { view: 'tree' } },
            { title: this.$gettext('List'), icon: mdiFormatListBulletedSquare, value: { view: 'list' } }
          ]
        },
        aside.publish,
        aside.trashed,
        {
          key: 'status',
          title: this.$gettext('status'),
          items: [
            { title: this.$gettext('All'), icon: mdiPlaylistCheck, value: { status: null } },
            { title: this.$gettext('Enabled'), icon: mdiEye, value: { status: 1 } },
            { title: this.$gettext('Hidden'), icon: mdiEyeOffOutline, value: { status: 2 } },
            { title: this.$gettext('Disabled'), icon: mdiEyeOff, value: { status: 0 } }
          ]
        },
        {
          key: 'cache',
          title: this.$gettext('cache'),
          items: [
            { title: this.$gettext('All'), icon: mdiPlaylistCheck, value: { cache: null } },
            { title: this.$gettext('No cache'), icon: mdiClockAlertOutline, value: { cache: 0 } }
          ]
        },
        aside.editor,
        ...(this.languages.available.length > 1
          ? [
              {
                key: 'translation',
                title: this.$gettext('translation'),
                items: [
                  { title: this.$gettext('All'), icon: mdiPlaylistCheck, value: { translation: null } },
                  {
                    title: this.$gettext('Needs update'),
                    icon: mdiSync,
                    count: this.counts.translations?.stale,
                    value: { translation: 'stale' }
                  },
                  {
                    title: this.$gettext('Missing'),
                    icon: mdiPlusCircleOutline,
                    count: this.counts.translations?.missing,
                    value: { translation: 'missing' }
                  },
                  {
                    title: this.$gettext('AI draft'),
                    icon: mdiRobotOutline,
                    count: this.counts.translations?.ai,
                    value: { translation: 'ai' }
                  }
                ]
              }
            ]
          : [])
      ]
    },

    // opens the page in the shown language, missing variants open the source language and the editor offers to create them
    route(item) {
      return { name: 'page:detail', params: { id: item.id }, query: item.lang ? { lang: item.lang } : {} }
    }
  },

  element: {
    list: 'ElementListItems',
    defaults: { trashed: 'WITHOUT', publish: null, editor: null, lang: null },
    context:
      'The user is viewing the shared element list. Focus on finding and managing shared elements using the element tools unless the user explicitly asks for another task.',

    texts() {
      return {
        title: this.$gettext('Shared elements'),
        label: this.$gettext('Elements'),
        info: this.$gettext('AI can find and manage shared elements based on your input')
      }
    }
  },

  file: {
    list: 'FileListItems',
    defaults: { trashed: 'WITHOUT', publish: null, editor: null, lang: null },
    context:
      'The user is viewing the media file list. Focus on finding and managing files using the file tools unless the user explicitly asks for another task.',

    texts() {
      return {
        title: this.$gettext('Media'),
        label: this.$gettext('Media'),
        info: this.$gettext('AI can find and manage media files based on your input')
      }
    }
  }
}

/**
 * Returns the filter sections shared by all list views
 */
export function listAside(vm) {
  return {
    publish: {
      key: 'publish',
      title: vm.$gettext('publish'),
      items: [
        { title: vm.$gettext('All'), icon: mdiPlaylistCheck, value: { publish: null } },
        { title: vm.$gettext('Published'), icon: mdiPublish, value: { publish: 'PUBLISHED' } },
        { title: vm.$gettext('Scheduled'), icon: mdiClockOutline, value: { publish: 'SCHEDULED' } },
        { title: vm.$gettext('Drafts'), icon: mdiPencil, value: { publish: 'DRAFT' } }
      ]
    },
    trashed: {
      key: 'trashed',
      title: vm.$gettext('trashed'),
      items: [
        { title: vm.$gettext('All'), icon: mdiPlaylistCheck, value: { trashed: 'WITH' } },
        { title: vm.$gettext('Available only'), icon: mdiDeleteOff, value: { trashed: 'WITHOUT' } },
        { title: vm.$gettext('Only trashed'), icon: mdiDelete, value: { trashed: 'ONLY' } }
      ]
    },
    editor: {
      key: 'editor',
      title: vm.$gettext('editor'),
      items: [
        { title: vm.$gettext('All'), icon: mdiPlaylistCheck, value: { editor: null } },
        { title: vm.$gettext('Edited by me'), icon: mdiAccount, value: { editor: vm.user.me?.email } },
        { title: vm.$gettext('AI drafts'), icon: mdiRobotOutline, value: { editor: AI_EDITOR } }
      ]
    },
    lang: {
      key: 'lang',
      title: vm.$gettext('languages'),
      items: languageFilter(mdiPlaylistCheck, mdiTranslate)
    }
  }
}
