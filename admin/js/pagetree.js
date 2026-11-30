/**
 * @license MIT, https://opensource.org/license/mit
 */

import { mdiArrowDown, mdiArrowRight, mdiArrowUp } from '@mdi/js'
import { dragContext } from '@he-tree/vue'
import { PAGE_LIMIT } from './graphql'
import { COPY_PAGE, INSERT_PAGE, MOVE_PAGE } from './pages'

const ARROW_KEYS = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight']

// fields of the page tree rows, event patches only update these or already set ones
export const PAGE_TREE_FIELDS = new Set([
  'access',
  'cache',
  'created_at',
  'deleted_at',
  'domain',
  'editor',
  'has',
  'id',
  'lang',
  'latest_id',
  'name',
  'parent_id',
  'path',
  'publish_at',
  'published',
  'restricted',
  'source',
  'stale',
  'status',
  'tag',
  'theme',
  'title',
  'to',
  'type',
  'updated_at',
  'variant_deleted_at'
])

/**
 * Structure of the page tree: selection, loading subpages, inserting, copying and moving pages.
 * It's the only code operating on the he-tree, other mixins and the component use its methods.
 *
 * Requires the embed prop, the user and messages properties, the "tree" ref (he-tree Draggable)
 * and the allowed(), create(), invalidate(), keyAction(), pages() and reload() methods.
 * The component must increment "generation" whenever it replaces the tree items.
 *
 * Provides for the tree nodes ("stats"):
 * - nodes(ids): loaded nodes, all or those of the page IDs
 * - focused(): node focused in the tree while the tree has the focus
 * - attach(), detach(): adds or removes a node
 * - opened(), reopen(ids): IDs of the open nodes and opens exactly the nodes of the IDs again
 * - tree(open), fetch(parent): loads the root or child pages incl. the open subtrees
 * - selected(), toggle(), toggleCheck(stat), uncheck(), allChecked, isChecked: checked nodes
 * - tops(list), checkedAncestor(stat, set): nodes without checked ancestors
 * - update(stat, fcn), updateHas(stat, delta): change a node and its subtree or its descendant count
 * - menus, pasteAction: paste/insert submenus of a node and the paste handler for the clipboard
 * - gone(generation): if the tree was left or reloaded since the generation
 * - load(), expand(), insert(), copy(), cut(), paste(), move(), change(), reorder(), treeKey():
 *   handlers of the node menus, the he-tree events and the keyboard
 */

export const pageTree = {
  data() {
    return {
      clip: null,
      // incremented whenever the tree items are replaced, the nodes of earlier loads are detached then
      generation: 0,
      keyOrigin: null,
      origin: null,
      treeRef: null
    }
  },

  mounted() {
    // $refs aren't reactive, the tree must be available as reactive property for isChecked
    this.treeRef = this.$refs.tree
  },

  computed: {
    allChecked() {
      const stats = this.treeRef?.statsFlat || []
      return stats.length > 0 && stats.every((stat) => stat._checked)
    },

    isChecked() {
      return !!this.treeRef?.statsFlat.some((stat) => stat._checked)
    },

    // submenus of a page node, each applied before, into or after the page
    menus() {
      const list = []

      if (this.pasteAction) {
        list.push({ label: this.$gettext('Paste'), fn: this.pasteAction })
      }

      if (!this.embed && this.user.can('page:add')) {
        list.push({ label: this.$gettext('Insert'), fn: this.insert })
      }

      return list
    },

    // pastes copied pages or moves cut pages if the user is allowed to, otherwise null
    pasteAction() {
      if (this.embed) {
        return null
      }

      if (this.clip?.type === 'copy' && this.user.can('page:add')) {
        return this.paste
      }

      if (this.clip?.type === 'cut' && this.user.can('page:move')) {
        return this.move
      }

      return null
    },

    places() {
      return [
        { icon: mdiArrowUp, label: this.$gettext('Before'), idx: 0 },
        { icon: mdiArrowRight, label: this.$gettext('Into'), idx: null },
        { icon: mdiArrowDown, label: this.$gettext('After'), idx: 1 }
      ]
    }
  },

  methods: {
    // adds the page as node to the parent node (root if NULL) at the position (last if undefined)
    attach(page, parent = null, pos = undefined) {
      this.$refs.tree.add(page, parent, pos)
    },

    // removes the node incl. its children from the tree
    detach(stat) {
      // drop() and purge() may finish after the tree was left
      this.$refs.tree?.remove(stat)
    },

    // the page of the tree node the actions are applied to
    entry(stat) {
      return stat.data
    },

    // loads the root pages or the child pages of the parent page
    fetch(parent = null, page = 1, limit = PAGE_LIMIT) {
      return this.pages({ parent_id: parent }, page, limit, undefined, this.$gettext('Error fetching pages'))
    },

    // node focused in the tree while the tree has the focus
    focused() {
      return this.$refs.tree?.$el?.contains(document.activeElement) ? this.$refs.tree.activeDescendant || null : null
    },

    // returns if the tree was left or reloaded since the passed generation
    gone(generation) {
      return generation !== this.generation || !this.$refs.tree
    },

    // loaded nodes, those of the page IDs only if passed
    nodes(ids = null) {
      const stats = this.$refs.tree?.statsFlat || []

      if (!ids) {
        return stats
      }

      const set = new Set(ids)
      return stats.filter((stat) => set.has(stat.data?.id))
    },

    // IDs of the open nodes
    opened() {
      return new Set(this.nodes().filter((stat) => stat.open && stat.data?.id).map((stat) => stat.data.id))
    },

    // opens the nodes of the page IDs and closes all others, e.g. after reloading the tree
    reopen(ids) {
      this.nodes().forEach((stat) => {
        stat.open = ids.has(stat.data?.id)
      })
    },

    selected() {
      return this.nodes().filter((stat) => stat._checked && stat.data?.id)
    },

    // loads the pages of the parent incl. the subtrees of the open page IDs
    tree(open, parent = null) {
      return this.fetch(parent).then(async (result) => {
        const data = result?.data || []

        await Promise.all(
          data.map(async (item) => {
            if (open.has(item.id)) {
              const children = await this.tree(open, item.id)
              item.children = children.data
            }
          })
        )

        return { ...result, data }
      })
    },

    // unchecks all nodes
    uncheck() {
      this.nodes().forEach((stat) => {
        stat._checked = false
      })
    },

    // returns the pages without those whose ancestors are in the list too
    tops(list) {
      const set = new Set(list)
      return list.filter((stat) => !this.checkedAncestor(stat, set))
    },

    checkedAncestor(stat, checked) {
      for (let parent = stat.parent; parent; parent = parent.parent) {
        if (checked.has(parent)) {
          return true
        }
      }
      return false
    },

    update(stat, fcn) {
      fcn(stat)
      stat.children?.forEach((child) => this.update(child, fcn))
    },

    // checks all pages if one is unchecked, otherwise unchecks all
    toggle() {
      const stats = this.nodes()
      const checked = stats.some((stat) => !stat._checked)

      stats.forEach((stat) => {
        stat._checked = checked
      })
    },

    // returns the parent, the position and the reference page for adding before (0), into (null) or after (1) the page
    // and if the page can be added to the tree; collapsed nodes with unloaded children must load
    // them incl. the new page instead, otherwise it would be their only known child
    target(stat, idx) {
      const siblings = this.$refs.tree.getSiblings(stat)
      const pos = siblings.indexOf(stat)
      const next = idx === null ? stat.children?.[0] : idx ? siblings[pos + 1] : stat
      const append = idx !== null || stat.open || stat.children?.length > 0

      return { parent: idx === null ? stat : stat.parent, pos, ref: next?.data.id || null, append }
    },

    position(stat) {
      const siblings = this.$refs.tree.getSiblings(stat)
      const next = siblings[siblings.indexOf(stat) + 1]

      return {
        id: stat.data.id,
        parent: stat.parent?.data.id || null,
        ref: next?.data.id || null
      }
    },

    load(stat) {
      if (stat.loading) {
        return
      }

      if (!stat.open && !stat.data.children) {
        stat.loading = true
        const generation = this.generation

        this.fetch(stat.data.id, stat.page ? stat.page + 1 : 1)
          .then((result) => {
            // the tree is gone if the list was left or reloaded meanwhile
            if (this.gone(generation)) {
              return
            }

            // fetch() reports its own errors and returns nothing then
            if (!Array.isArray(result?.data)) {
              stat.open = false
              return
            }

            this.$refs.tree.addMulti(result.data, stat, 0)
            this.$refs.tree._focusNode(stat)
            stat.page = result.currentPage || 1
          })
          .catch((error) => {
            stat.open = false
            this.messages.error(this.$gettext('Error fetching pages'), error, stat.data.id)
          })
          .finally(() => {
            stat.loading = false
          })
      }

      stat.open = !stat.open
    },

    expand() {
      const stat = this.$refs.tree.activeDescendant

      if (stat && stat.data.has && !stat.children.length) {
        this.load(stat)
      }
    },

    insert(stat, idx = null) {
      if (!this.allowed('add', 'page', this.lang)) {
        return
      }

      const generation = this.generation
      const { parent, pos, ref, append } = this.target(stat, idx)
      const node = this.create(parent ? { theme: parent.data.theme, type: parent.data.type } : {})

      if (idx === null && !stat.open && append) {
        this.load(stat)
      }

      return this.$apollo
        .mutate({
          mutation: INSERT_PAGE,
          variables: { input: node, parent: parent?.data.id ?? null, ref }
        })
        .then((result) => {
          node.id = result.data.addPage.id
          node.source = node.lang

          this.invalidate()

          // the tree is gone if the list was left or reloaded meanwhile
          if (this.gone(generation)) {
            return
          }

          if (append) {
            this.attach(node, parent, idx !== null ? pos + idx : 0)
          } else {
            this.load(stat)
          }

          this.updateHas(parent, 1)
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error inserting page'), error)
        })
    },

    copy(stat) {
      this.clip = { type: 'copy', stat: stat }
    },

    cut(stat) {
      this.nodes().forEach((stat) => {
        delete stat.cut
      })
      stat.cut = true

      this.clip = { type: 'cut', stat: stat }
    },

    // node of the clipboard page in the current tree, the clipboard is cleared if it's gone
    clipped() {
      const node = this.clip && this.nodes([this.clip.stat.data.id])[0]

      // reloading the tree replaces the nodes, so the one stored when cutting or copying is stale
      if (!node) {
        this.clip = null
      }

      return node || null
    },

    paste(stat, idx = null) {
      if (!this.allowed('add', 'page', this.lang)) {
        return
      }

      const node = this.clipped()

      if (!node) {
        return
      }

      const generation = this.generation
      const { parent, pos, ref, append } = this.target(stat, idx)
      const source = node.data

      // the server copies the page, its sub-pages and all language variants
      return this.$apollo
        .mutate({
          mutation: COPY_PAGE,
          variables: { id: source.id, parent: parent?.data.id ?? null, ref }
        })
        .then((result) => {
          const id = result.data.copyPage?.id

          if (!id) {
            throw new Error(this.$gettext('No data available'))
          }

          this.invalidate(true)

          // the tree is gone if the list was left or reloaded meanwhile
          if (this.gone(generation)) {
            return
          }

          // collapsed nodes load their children incl. the copy, so it isn't fetched on its own
          if (!append) {
            this.load(stat)
            this.updateHas(parent, (source.has || 0) + 1)
            return
          }

          return this.pages({ id: [id] }, 1, 1, undefined, this.$gettext('Error fetching page'), 'WITH').then((result) => {
            const item = result?.data?.[0]

            if (this.gone(generation)) {
              return
            }

            if (item) {
              this.attach(item, parent, idx !== null ? pos + idx : 0)

              if (idx === null) {
                stat.open = true
              }
            }

            this.updateHas(parent, (item?.has || 0) + 1)
          })
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error copying page'), error, stat.data?.id)
        })
    },

    move(stat, idx = null) {
      const node = this.clipped()

      if (!node) {
        return Promise.resolve(false)
      }

      const clip = this.clip
      const generation = this.generation
      clip.stat = node

      const origin = this.position(clip.stat)
      const { parent, pos, ref, append } = this.target(stat, idx)

      return this.movePage(clip.stat.data.id, parent?.data.id ?? null, ref).then((success) => {
        // the tree is gone if the list was left or reloaded meanwhile
        if (!success || this.gone(generation)) {
          return false
        }

        const clipIdx = this.$refs.tree.getSiblings(stat).indexOf(clip.stat)
        // he-tree removes the node before inserting it, so earlier siblings shift the target by one
        const index = idx !== null ? (clipIdx === pos ? pos : pos + idx - (clipIdx >= 0 && clipIdx < pos ? 1 : 0)) : 0

        const oldparent = clip.stat.parent
        const moved = (clip.stat.data.has || 0) + 1

        if (append) {
          this.$refs.tree.move(clip.stat, parent, index)

          if (idx === null) {
            stat.open = true
          }
        } else {
          this.$refs.tree.remove(clip.stat)
          this.load(stat)
        }

        delete clip.stat.cut

        if (this.clip === clip) {
          this.clip = null
        }

        this.updateHas(oldparent, -moved)
        this.updateHas(parent, moved)
        this.moved(origin)

        return true
      }).catch((error) => {
        this.messages.error(this.$gettext('Error moving page'), error)
        return false
      })
    },

    movePage(id, parentId, refId) {
      if (!this.allowed('move')) {
        return Promise.resolve(false)
      }

      return this.$apollo
        .mutate({
          mutation: MOVE_PAGE,
          variables: { id, parent: parentId, ref: refId }
        })
        .then(() => {
          this.invalidate()
          return true
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error moving page'), error)
          return false
        })
    },

    moved(origin) {
      if (!origin) {
        return
      }

      this.messages.add(this.$gettext('Page moved'), 'success', null, {
        label: this.$gettext('Undo'),
        handler: () => {
          this.movePage(origin.id, origin.parent, origin.ref).then((success) => {
            // the message may be undone after the tree was left
            if (success && !this.$?.isUnmounted) {
              this.reload(false)
            }
          })
        }
      })
    },

    updateHas(stat, delta) {
      // optimistically adjust the immediate parent's descendant count (`has`); only feeds the
      // "apply recursively (N)" hint, so grandparents stay approximate until the next reload
      if (stat?.data) {
        stat.data.has = Math.max(0, (stat.data.has || 0) + delta)
      }
    },

    // handles dropped pages only, he-tree also emits "change" for keyboard moves which reorder() saves
    // and the drag context still contains the last drag then; the dragged node is reset after dropping
    change() {
      if (!this.$refs.tree?.dragNode || !dragContext?.targetInfo) return

      const origin = this.origin
      this.origin = null

      // the change event is emitted after the node has been moved in the tree, also for drops
      // back at the original position which relocate() skips
      const stat = dragContext.startInfo.dragNode

      return this.relocate(stat, origin, dragContext.startInfo.parent, this.position(stat))
    },

    // alt+arrow keys move the focused page in the tree before reorder() runs, so remember where it was
    reorderStart(event) {
      if (!ARROW_KEYS.includes(event.key)) return

      const stat = this.$refs.tree?.activeDescendant
      this.keyOrigin = stat ? { origin: this.position(stat), parent: stat.parent } : null
    },

    reorder(event) {
      if (!ARROW_KEYS.includes(event.key)) return

      const start = this.keyOrigin
      this.keyOrigin = null

      this.$nextTick(() => {
        // the tree may be unmounted until the next tick
        const stat = this.$refs.tree?.activeDescendant
        if (!stat) return

        const target = this.position(stat)
        const origin = start?.origin.id === target.id ? start.origin : null

        return this.relocate(stat, origin, origin ? start.parent : undefined, target)
      })
    },

    // saves the position of a page moved in the tree, the descendant counts are updated if the
    // previous parent is passed; the saved position is restored by reloading if moving fails
    relocate(stat, origin, from = undefined, target = this.position(stat)) {
      // nothing to save for drops back at the original position or keyboard moves which
      // couldn't move the page, e.g. up from the first position
      if (origin && origin.parent === target.parent && origin.ref === target.ref) return

      const parent = stat.parent
      const moved = (stat.data.has || 0) + 1

      return this.movePage(target.id, target.parent, target.ref).then((success) => {
        if (!success) {
          // the move may fail after the tree was left
          if (!this.$?.isUnmounted) this.reload(false)
          return
        }

        if (from !== undefined) {
          this.updateHas(from, -moved)
          this.updateHas(parent, moved)
        }

        this.moved(origin)
      })
    },

    // runs the action of the shortcut for the focused page, see keyAction()
    treeKey(ev) {
      return this.keyAction(ev, this.$refs.tree.activeDescendant, 'list', 'tree')
    },

    toggleCheck(stat) {
      stat._checked = !stat._checked
    }
  }
}
