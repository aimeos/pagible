import { dragContext } from '@he-tree/vue'
import { pageTree } from '../../../js/pagetree'

function tree(fetch, stats = []) {
  const vm = {
    fetch,
    messages: { error: cy.stub() },
    $gettext: (msg) => msg,
    $refs: { tree: { statsFlat: stats, addMulti: cy.stub(), _focusNode: cy.stub() } }
  }

  for (const name of ['focused', 'load', 'nodes', 'opened', 'reopen', 'selected', 'toggle', 'tree', 'uncheck']) {
    vm[name] = pageTree.methods[name].bind(vm)
  }

  return vm
}

describe('pageTree', () => {
  describe('load()', () => {
    it('ignores clicks while the subpages are loading', () => {
      const fetch = cy.stub().returns(new Promise(() => {}))
      const vm = tree(fetch)
      const stat = { open: false, data: { id: '1' } }

      vm.load(stat)
      vm.load(stat)

      expect(fetch).to.have.been.calledOnce
      expect(stat.open).to.equal(true)
      expect(stat.loading).to.equal(true)
    })

    it('closes the node again if nothing was fetched', () => {
      let done
      const vm = tree(cy.stub().returns(new Promise((resolve) => (done = resolve))))
      const stat = { open: false, data: { id: '1' } }

      vm.load(stat)
      done(undefined)

      cy.wrap(stat).its('loading').should('equal', false).then(() => {
        expect(stat.open).to.equal(false)
        expect(vm.$refs.tree.addMulti).not.to.have.been.called
      })
    })

    it('reports errors while adding the subpages', () => {
      const vm = tree(cy.stub().resolves({ data: [{ id: '2' }], currentPage: 1 }))
      vm.$refs.tree.addMulti.throws(new Error('failed'))
      const stat = { open: false, data: { id: '1' } }

      vm.load(stat)

      cy.wrap(stat).its('loading').should('equal', false).then(() => {
        expect(stat.open).to.equal(false)
        expect(vm.messages.error).to.have.been.calledWith('Error fetching pages')
      })
    })
  })

  describe('nodes()', () => {
    it('returns all loaded nodes or those of the page IDs', () => {
      const stats = [{ data: { id: '1' } }, { data: { id: '2' } }, { data: null }]
      const vm = tree(cy.stub(), stats)

      expect(vm.nodes()).to.equal(stats)
      expect(vm.nodes(['2', '3'])).to.deep.equal([stats[1]])
      expect(vm.nodes(new Set(['1']))).to.deep.equal([stats[0]])
    })

    it('returns no nodes without a tree', () => {
      const vm = tree(cy.stub())
      vm.$refs = {}

      expect(vm.nodes()).to.deep.equal([])
      expect(vm.selected()).to.deep.equal([])
    })
  })

  describe('opened() and reopen()', () => {
    it('restores the open state of the nodes by page ID', () => {
      const stats = [{ open: true, data: { id: '1' } }, { open: false, data: { id: '2' } }, { open: true, data: {} }]
      const vm = tree(cy.stub(), stats)
      const open = vm.opened()

      expect([...open]).to.deep.equal(['1'])

      // the nodes are replaced after reloading the tree
      vm.$refs.tree.statsFlat = [{ open: false, data: { id: '1' } }, { open: true, data: { id: '2' } }]
      vm.reopen(open)
      expect(vm.$refs.tree.statsFlat.map((stat) => stat.open)).to.deep.equal([true, false])
    })
  })

  describe('uncheck()', () => {
    it('unchecks all nodes', () => {
      const stats = [{ _checked: true }, { _checked: true }]
      const vm = tree(cy.stub(), stats)

      vm.uncheck()
      expect(stats.map((stat) => stat._checked)).to.deep.equal([false, false])
    })
  })

  describe('focused()', () => {
    it('returns the active node only while the tree has the focus', () => {
      const el = document.createElement('button')
      const vm = tree(cy.stub())
      const stat = { data: { id: '1' } }

      document.body.appendChild(el)
      Object.assign(vm.$refs.tree, { $el: document.createElement('div'), activeDescendant: stat })

      expect(vm.focused()).to.equal(null)

      vm.$refs.tree.$el.appendChild(el)
      document.body.appendChild(vm.$refs.tree.$el)
      el.focus()
      expect(vm.focused()).to.equal(stat)
      vm.$refs.tree.$el.remove()
    })
  })

  describe('tree()', () => {
    it('loads the children of the open pages', () => {
      const fetch = cy.stub()
      fetch.withArgs(null).resolves({ data: [{ id: '1' }, { id: '2' }], currentPage: 1 })
      fetch.withArgs('1').resolves({ data: [{ id: '3' }] })
      fetch.withArgs('3').resolves(undefined)
      const vm = tree(fetch)

      return vm.tree(new Set(['1', '3'])).then((result) => {
        expect(fetch).to.have.been.calledThrice
        expect(result.currentPage).to.equal(1)
        expect(result.data).to.deep.equal([{ id: '1', children: [{ id: '3', children: [] }] }, { id: '2' }])
      })
    })
  })

  describe('toggle()', () => {
    it('checks all pages if one is unchecked, otherwise unchecks all', () => {
      const stats = [{ _checked: true }, { _checked: false }]
      const vm = tree(cy.stub(), stats)

      vm.toggle()
      expect(stats.map((stat) => stat._checked)).to.deep.equal([true, true])

      vm.toggle()
      expect(stats.map((stat) => stat._checked)).to.deep.equal([false, false])
    })
  })

  describe('insert()', () => {
    function inserter(mutate) {
      const vm = {
        $apollo: { mutate },
        $gettext: (msg) => msg,
        $refs: { tree: { add: cy.stub(), getSiblings: (stat) => [stat] } },
        allowed: () => true,
        create: (props) => ({ ...props, lang: 'en' }),
        invalidate: cy.stub(),
        load: cy.stub(),
        messages: { error: cy.stub() },
        generation: 0,
        updateHas: cy.stub()
      }

      for (const name of ['attach', 'gone', 'insert', 'target']) {
        vm[name] = pageTree.methods[name].bind(vm)
      }

      return vm
    }

    it('loads unloaded children after inserting into a collapsed page', () => {
      const vm = inserter(cy.stub().resolves({ data: { addPage: { id: 'new' } } }))
      const stat = { open: false, children: [], data: { id: 'parent', has: 2 } }

      return vm.insert(stat).then(() => {
        expect(vm.load).to.have.been.calledOnceWith(stat)
        expect(vm.load).to.have.been.calledAfter(vm.$apollo.mutate)
        expect(vm.$refs.tree.add).not.to.have.been.called
      })
    })

    it('opens collapsed pages with loaded children and adds the page first', () => {
      const vm = inserter(cy.stub().resolves({ data: { addPage: { id: 'new' } } }))
      const child = { data: { id: 'child' } }
      const stat = { open: false, children: [child], data: { id: 'parent', has: 1 } }
      vm.load.callsFake(() => (stat.open = true))

      return vm.insert(stat).then(() => {
        expect(vm.load).to.have.been.calledBefore(vm.$apollo.mutate)
        expect(vm.$apollo.mutate.firstCall.args[0].variables.ref).to.equal('child')
        expect(vm.$refs.tree.add).to.have.been.calledOnceWith(Cypress.sinon.match({ id: 'new' }), stat, 0)
      })
    })
  })

  describe('insert() after unmount', () => {
    it('stops if the tree is gone after adding the page', () => {
      const tree = { add: cy.stub(), getSiblings: (stat) => [stat] }
      const vm = {
        $refs: { tree },
        $gettext: (msg) => msg,
        allowed: () => true,
        create: (props) => ({ ...props, lang: 'en' }),
        invalidate: cy.stub(),
        load: cy.stub(),
        messages: { error: cy.stub() },
        generation: 0,
        updateHas: cy.stub()
      }
      vm.$apollo = {
        mutate: cy.stub().callsFake(() => {
          vm.$refs.tree = undefined
          return Promise.resolve({ data: { addPage: { id: 'new' } } })
        })
      }

      for (const name of ['attach', 'gone', 'insert', 'target']) {
        vm[name] = pageTree.methods[name].bind(vm)
      }

      return vm.insert({ open: true, children: [], data: { id: 'parent', has: 0 } }).then(() => {
        expect(tree.add).not.to.have.been.called
        expect(vm.invalidate).to.have.been.calledOnce
        expect(vm.messages.error).not.to.have.been.called
      })
    })
  })

  describe('change()', () => {
    it('ignores keyboard moves without a dragged node', () => {
      const vm = { $refs: { tree: { dragNode: null } }, movePage: cy.stub() }

      pageTree.methods.change.call(vm)

      expect(vm.movePage).not.to.have.been.called
    })

    it('reloads the tree if moving the dropped page fails', () => {
      const node = { data: { id: 'moved', has: 0 } }
      const vm = {
        $refs: { tree: { dragNode: node } },
        movePage: cy.stub().resolves(false),
        position: () => ({ id: 'moved', parent: 'new', ref: null }),
        relocate: pageTree.methods.relocate,
        reload: cy.stub(),
        updateHas: cy.stub(),
        moved: cy.stub()
      }
      cy.stub(dragContext, 'startInfo').get(() => ({ dragNode: node, parent: { data: { id: 'old' } } }))
      cy.stub(dragContext, 'targetInfo').get(() => ({ parent: { data: { id: 'new' } } }))

      return pageTree.methods.change.call(vm).then(() => {
        expect(vm.reload).to.have.been.calledOnceWith(false)
        expect(vm.updateHas).not.to.have.been.called
        expect(vm.moved).not.to.have.been.called
      })
    })

    it('ignores pages dropped at their original position', () => {
      const node = { data: { id: 'moved', has: 0 } }
      const vm = {
        $refs: { tree: { dragNode: node } },
        origin: { id: 'moved', parent: 'old', ref: 'next' },
        movePage: cy.stub(),
        position: () => ({ id: 'moved', parent: 'old', ref: 'next' }),
        relocate: pageTree.methods.relocate
      }
      cy.stub(dragContext, 'startInfo').get(() => ({ dragNode: node, parent: { data: { id: 'old' } } }))
      cy.stub(dragContext, 'targetInfo').get(() => ({ parent: { data: { id: 'old' } } }))

      pageTree.methods.change.call(vm)

      expect(vm.movePage).not.to.have.been.called
      expect(vm.origin).to.equal(null)
    })

    it('updates the page counts of both parents after dropping a page', () => {
      const oldparent = { data: { id: 'old', has: 3 } }
      const newparent = { data: { id: 'new', has: 0 } }
      const node = { parent: newparent, data: { id: 'moved', has: 1 } }
      const vm = {
        $refs: { tree: { dragNode: node } },
        origin: { id: 'moved', parent: 'old', ref: null },
        movePage: cy.stub().resolves(true),
        position: () => ({ id: 'moved', parent: 'new', ref: null }),
        relocate: pageTree.methods.relocate,
        updateHas: pageTree.methods.updateHas,
        moved: cy.stub()
      }
      cy.stub(dragContext, 'startInfo').get(() => ({ dragNode: node, parent: oldparent }))
      cy.stub(dragContext, 'targetInfo').get(() => ({ parent: newparent }))

      return pageTree.methods.change.call(vm).then(() => {
        expect(vm.movePage).to.have.been.calledOnceWith('moved', 'new', null)
        expect(oldparent.data.has).to.equal(1)
        expect(newparent.data.has).to.equal(2)
        expect(vm.moved).to.have.been.calledOnceWith({ id: 'moved', parent: 'old', ref: null })
      })
    })
  })

  describe('reorder()', () => {
    it('reloads the tree if saving the keyboard move fails', () => {
      const stat = { data: { id: 'moved' } }
      const vm = {
        $nextTick: (fcn) => fcn(),
        $refs: { tree: { activeDescendant: stat } },
        movePage: cy.stub().resolves(false),
        position: () => ({ id: 'moved', parent: null, ref: null }),
        relocate: pageTree.methods.relocate,
        reload: cy.stub()
      }

      pageTree.methods.reorder.call(vm, { key: 'ArrowUp' })

      cy.wrap(vm.reload).should('have.been.calledOnceWith', false)
    })

    function reorderer(stat, positions) {
      const vm = {
        $nextTick: (fcn) => fcn(),
        $refs: { tree: { activeDescendant: stat } },
        movePage: cy.stub().resolves(true),
        position: cy.stub(),
        relocate: pageTree.methods.relocate,
        reload: cy.stub(),
        updateHas: cy.stub(),
        moved: cy.stub()
      }
      positions.forEach((pos, idx) => vm.position.onCall(idx).returns(pos))

      return vm
    }

    it('updates the page counts and offers undo after a keyboard move', () => {
      const oldparent = { data: { id: 'old' } }
      const newparent = { data: { id: 'new' } }
      const stat = { parent: oldparent, data: { id: 'moved', has: 2 } }
      const origin = { id: 'moved', parent: 'old', ref: 'next' }
      const vm = reorderer(stat, [origin, { id: 'moved', parent: 'new', ref: null }])

      pageTree.methods.reorderStart.call(vm, { key: 'ArrowLeft' })
      stat.parent = newparent // he-tree moves the page between both handlers
      pageTree.methods.reorder.call(vm, { key: 'ArrowLeft' })

      cy.wrap(vm.moved).should('have.been.calledOnceWith', origin).then(() => {
        expect(vm.movePage).to.have.been.calledOnceWith('moved', 'new', null)
        expect(vm.updateHas).to.have.been.calledWith(oldparent, -3)
        expect(vm.updateHas).to.have.been.calledWith(newparent, 3)
        expect(vm.reload).not.to.have.been.called
      })
    })

    it('does not save keyboard moves which did not move the page', () => {
      const stat = { parent: null, data: { id: 'moved' } }
      const pos = { id: 'moved', parent: null, ref: 'next' }
      const vm = reorderer(stat, [pos, { ...pos }])

      pageTree.methods.reorderStart.call(vm, { key: 'ArrowUp' })
      pageTree.methods.reorder.call(vm, { key: 'ArrowUp' })

      expect(vm.movePage).not.to.have.been.called
      expect(vm.moved).not.to.have.been.called
    })

    it('ignores keyboard moves after the tree is unmounted', () => {
      const vm = reorderer({ data: { id: 'moved' } }, [])
      vm.$refs = {}

      pageTree.methods.reorder.call(vm, { key: 'ArrowUp' })

      expect(vm.movePage).not.to.have.been.called
    })

    it('ignores keys other than the arrow keys', () => {
      const vm = reorderer({ data: { id: 'moved' } }, [])

      pageTree.methods.reorderStart.call(vm, { key: 'Enter' })
      pageTree.methods.reorder.call(vm, { key: 'Enter' })

      expect(vm.keyOrigin).to.be.undefined
      expect(vm.movePage).not.to.have.been.called
    })
  })

  describe('detach()', () => {
    it('ignores pages removed after the tree is unmounted', () => {
      expect(() => pageTree.methods.detach.call({ $refs: {} }, { data: { id: '1' } })).not.to.throw()
    })
  })

  describe('relocate()', () => {
    it('reloads no unmounted tree if moving the page fails', () => {
      const vm = {
        $: { isUnmounted: true },
        movePage: cy.stub().resolves(false),
        reload: cy.stub(),
        moved: cy.stub()
      }
      const stat = { data: { id: 'moved' } }

      return pageTree.methods.relocate.call(vm, stat, null, undefined, { id: 'moved', parent: 'new', ref: null }).then(() => {
        expect(vm.reload).not.to.have.been.called
        expect(vm.moved).not.to.have.been.called
      })
    })
  })

  describe('moved()', () => {
    it('reloads no unmounted tree after undoing', () => {
      const vm = {
        $: { isUnmounted: true },
        $gettext: (msg) => msg,
        messages: { add: cy.stub() },
        movePage: cy.stub().resolves(true),
        reload: cy.stub()
      }

      pageTree.methods.moved.call(vm, { id: 'moved', parent: 'old', ref: null })
      vm.messages.add.firstCall.args[3].handler()

      return new Promise((resolve) => setTimeout(resolve)).then(() => {
        expect(vm.movePage).to.have.been.calledOnceWith('moved', 'old', null)
        expect(vm.reload).not.to.have.been.called
      })
    })
  })

  describe('paste()', () => {
    function paster() {
      const source = { data: { id: 'source' } }
      const vm = {
        clip: { type: 'copy', stat: source },
        generation: 0,
        $apollo: { mutate: cy.stub().resolves({ data: { copyPage: { id: 'copy' } } }) },
        $gettext: (msg) => msg,
        $refs: { tree: { add: cy.stub(), getSiblings: (s) => [s], statsFlat: [source] } },
        allowed: () => true,
        invalidate: cy.stub(),
        load: cy.stub(),
        messages: { error: cy.stub() },
        pages: cy.stub().resolves({ data: [{ id: 'copy', has: 0 }] }),
        updateHas: cy.stub()
      }

      for (const name of ['attach', 'clipped', 'gone', 'nodes', 'paste', 'target']) {
        vm[name] = pageTree.methods[name].bind(vm)
      }

      return vm
    }

    it('adds the copy to a collapsed page with loaded children and opens it', () => {
      const stat = { open: false, children: [{ data: { id: 'child' } }], data: { id: 'parent', has: 1 } }
      const vm = paster()

      return vm.paste(stat).then(() => {
        expect(vm.$refs.tree.add).to.have.been.calledOnceWith({ id: 'copy', has: 0 }, stat, 0)
        expect(vm.load).not.to.have.been.called
        expect(stat.open).to.be.true
      })
    })

    it('loads the children of a collapsed page incl. the copy if they are unknown', () => {
      const stat = { open: false, children: [], data: { id: 'parent', has: 1 } }
      const vm = paster()

      return vm.paste(stat).then(() => {
        expect(vm.$refs.tree.add).not.to.have.been.called
        expect(vm.load).to.have.been.calledOnceWith(stat)
      })
    })
  })

  describe('move()', () => {
    function mover() {
      const clip = { stat: { parent: null, data: { id: 'moved', has: 0 }, cut: true } }
      const vm = {
        clip,
        generation: 0,
        $gettext: (msg) => msg,
        $refs: { tree: { getSiblings: (s) => [s], move: cy.stub(), remove: cy.stub(), statsFlat: [clip.stat] } },
        load: cy.stub(),
        messages: { error: cy.stub() },
        movePage: cy.stub().resolves(true),
        moved: cy.stub(),
        position: () => ({ id: 'moved', parent: null, ref: null }),
        updateHas: cy.stub()
      }

      for (const name of ['clipped', 'gone', 'move', 'nodes', 'target']) {
        vm[name] = pageTree.methods[name].bind(vm)
      }

      return { vm, clip }
    }

    it('loads the children of a collapsed page instead of adding the moved page alone', () => {
      const stat = { open: false, children: [], data: { id: 'parent', has: 2 } }
      const { vm, clip } = mover()

      return vm.move(stat).then((success) => {
        expect(success).to.be.true
        expect(vm.$refs.tree.move).not.to.have.been.called
        expect(vm.$refs.tree.remove).to.have.been.calledOnceWith(clip.stat)
        expect(vm.load).to.have.been.calledOnceWith(stat)
        expect(clip.stat.cut).to.be.undefined
      })
    })

    it('moves the page into a collapsed page with loaded children and opens it', () => {
      const stat = { open: false, children: [{ data: { id: 'child' } }], data: { id: 'parent', has: 1 } }
      const { vm, clip } = mover()

      return vm.move(stat).then(() => {
        expect(vm.$refs.tree.move).to.have.been.calledOnceWith(clip.stat, stat, 0)
        expect(vm.load).not.to.have.been.called
        expect(stat.open).to.be.true
      })
    })

    it('stops if the tree is gone after moving the page', () => {
      const stat = { open: true, children: [], data: { id: 'parent', has: 0 } }
      const { vm } = mover()
      const tree = vm.$refs.tree
      vm.movePage.callsFake(() => {
        vm.$refs.tree = undefined
        return Promise.resolve(true)
      })

      return vm.move(stat).then((success) => {
        expect(success).to.be.false
        expect(tree.move).not.to.have.been.called
        expect(vm.updateHas).not.to.have.been.called
        expect(vm.messages.error).not.to.have.been.called
      })
    })

    it('reports errors after moving the page', () => {
      const stat = { open: true, children: [], data: { id: 'parent', has: 0 } }
      const { vm } = mover()
      vm.$refs.tree.move.throws(new Error('failed'))

      return vm.move(stat).then((success) => {
        expect(success).to.be.false
        expect(vm.messages.error).to.have.been.calledWith('Error moving page')
      })
    })

    it('moves the page into open pages directly', () => {
      const stat = { open: true, children: [], data: { id: 'parent', has: 0 } }
      const { vm, clip } = mover()

      return vm.move(stat).then(() => {
        expect(vm.$refs.tree.move).to.have.been.calledOnceWith(clip.stat, stat, 0)
        expect(vm.$refs.tree.remove).not.to.have.been.called
        expect(vm.load).not.to.have.been.called
      })
    })
  })
})
