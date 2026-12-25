import { fileTranslateBatch } from '../../../js/filetranslatebatch'

describe('fileTranslateBatch', () => {
  it('stops translating after unmounting', () => {
    const vm = {
      ...fileTranslateBatch.data(),
      languages: { available: ['en', 'de'] },
      messages: { add: cy.stub(), error: cy.stub() },
      user: { can: () => true },
      patchItems: cy.stub(),
      invalidate: cy.stub(),
      hydrate: (entry) => entry,
      $gettext: (msg) => msg,
      $ngettext: (one, many, num) => (num === 1 ? one : many)
    }

    for (const [name, fn] of Object.entries(fileTranslateBatch.methods)) {
      vm[name] = fn.bind(vm)
    }

    const files = Array.from({ length: 100 }, (_, i) => ({ id: `f${i}`, description: { en: 'Text' } }))

    vm.$apollo = {
      mutate: cy.stub().callsFake(({ variables }) => {
        // unmounted while the first chunk is translated
        fileTranslateBatch.beforeUnmount.call(vm)
        return Promise.resolve({ data: { translateFiles: variables.id.map((id) => ({ id })) } })
      })
    }

    return vm.translateDescriptions(files).then(() => {
      expect(vm.$apollo.mutate).to.have.been.calledOnce
      expect(vm.patchItems).not.to.have.been.called
      expect(vm.messages.add).not.to.have.been.called
      expect(vm.messages.error).not.to.have.been.called
      expect(vm.translating).to.equal(null)
    })
  })

  it('does not translate without file:save or text:translate permission', () => {
    const vm = {
      ...fileTranslateBatch.data(),
      languages: { available: ['en', 'de'] },
      messages: { denied: cy.stub() },
      user: { can: (perm) => perm === 'file:save' },
      $apollo: { mutate: cy.stub() }
    }

    for (const [name, fn] of Object.entries(fileTranslateBatch.methods)) {
      vm[name] = fn.bind(vm)
    }

    return vm.translateDescriptions([{ id: 'f1', description: { en: 'Text' } }]).then(() => {
      expect(vm.messages.denied).to.have.been.calledOnce
      expect(vm.$apollo.mutate).not.to.have.been.called
    })
  })
})
