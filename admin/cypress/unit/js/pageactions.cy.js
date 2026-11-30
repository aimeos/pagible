import { pageActions } from '../../../js/pageactions'

describe('pageActions', () => {
  describe('saveProps()', () => {
    it('resolves the saved pages even if fetching the changed rows fails', () => {
      const vm = {
        lang: 'en',
        $apollo: { mutate: cy.stub().resolves({ data: { bulkPage: { ids: ['1'] } } }) },
        $gettext: (msg) => msg,
        failed: (action) => `Error ${action}`,
        invalidate: cy.stub(),
        messages: { add: cy.stub(), error: cy.stub() },
        nodes: () => [],
        patchItems: cy.stub(),
        refetch: cy.stub().rejects(new Error('offline'))
      }

      return pageActions.methods.saveProps.call(vm, { input: { status: 1 } }, ['1']).then((saved) => {
        expect([...saved]).to.deep.equal(['1'])
        expect(vm.patchItems).to.have.been.calledOnce
        expect(vm.messages.error).to.have.been.calledOnceWith('Error fetching pages')
      })
    })

    it('applies the saved values if saving the source language fails', () => {
      const mutate = cy.stub()
      mutate.onFirstCall().resolves({ data: { bulkPage: { ids: ['1'] } } })
      mutate.onSecondCall().rejects(new Error('denied'))

      const vm = {
        lang: 'de',
        $apollo: { mutate },
        $gettext: (msg) => msg,
        failed: (action) => `Error ${action}`,
        invalidate: cy.stub(),
        messages: { add: cy.stub(), error: cy.stub() },
        nodes: () => [],
        patchItems: cy.stub(),
        refetch: cy.stub()
      }

      return pageActions.methods.saveProps.call(vm, { input: { status: 1, lang: 'en' } }, ['1']).then((saved) => {
        expect([...saved]).to.deep.equal(['1'])
        expect(vm.patchItems).to.have.been.calledOnce
        expect(vm.invalidate).to.have.been.calledOnceWith(true)
        expect(vm.messages.error).to.have.been.calledOnceWith('Error save')
      })
    })
  })

  describe('clear()', () => {
    it('reports the number of cleared pages returned by the server', () => {
      const vm = {
        $apollo: { mutate: cy.stub().resolves({ data: { clearCache: 0 } }) },
        $gettext: (msg) => msg,
        $ngettext: (one, many, num) => (num === 1 ? one : many),
        messages: { add: cy.stub(), error: cy.stub() },
        user: { can: () => true }
      }

      return pageActions.methods.clear.call(vm, [{ data: { id: '1' } }]).then(() => {
        expect(vm.messages.add).to.have.been.calledOnceWith('Cache cleared for %{num} pages.', 'success')
      })
    })

    it('denies clearing the cache without permission', () => {
      const vm = { $apollo: { mutate: cy.stub() }, user: { can: () => false }, messages: { denied: cy.stub() } }

      pageActions.methods.clear.call(vm, [{ data: { id: '1' } }])

      expect(vm.messages.denied).to.have.been.calledOnce
      expect(vm.$apollo.mutate).not.to.have.been.called
    })
  })

  describe('editProps()', () => {
    it('denies editing the properties without permission for the language', () => {
      const canLang = cy.stub().returns(false)
      const vm = { lang: 'de', user: { canLang }, messages: { denied: cy.stub() }, saveProps: cy.stub() }

      return pageActions.methods.editProps.call(vm, [{ data: { id: '1' } }]).then(() => {
        expect(canLang).to.have.been.calledOnceWith('page:save', 'de')
        expect(vm.messages.denied).to.have.been.calledOnce
        expect(vm.saveProps).not.to.have.been.called
      })
    })
  })

  describe('editAccess()', () => {
    it('denies editing the access without permission', () => {
      const vm = { user: { can: () => false }, messages: { denied: cy.stub() } }

      return pageActions.methods.editAccess.call(vm, [{ data: { id: '1' } }]).then(() => {
        expect(vm.messages.denied).to.have.been.calledOnce
      })
    })
  })

  describe('trashed()', () => {
    it('ignores undoing after the list was left', () => {
      const vm = {
        $: { isUnmounted: true },
        $gettext: (msg) => msg,
        $ngettext: (one) => one,
        failed: (action) => `Error ${action}`,
        messages: { add: cy.stub() },
        mutate: cy.stub().resolves(true),
        reload: cy.stub(),
        user: { can: () => true }
      }

      pageActions.methods.trashed.call(vm, ['1'])
      vm.messages.add.firstCall.args[3].handler()

      return new Promise((resolve) => setTimeout(resolve)).then(() => {
        expect(vm.mutate).not.to.have.been.called
        expect(vm.reload).not.to.have.been.called
      })
    })
  })
})
