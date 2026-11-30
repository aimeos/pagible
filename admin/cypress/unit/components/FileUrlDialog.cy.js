import FileUrlDialog from '../../../js/components/FileUrlDialog.vue'
import { apolloClient } from '../../../js/graphql'
import { useMessageStore, useUserStore } from '../../../js/stores'

const stubs = {
}

function mountDialog(props = {}, permission = { 'file:add': true }) {
  return cy.mount(FileUrlDialog, {
    props: {
      modelValue: true,
      ...props,
    },
    global: {
      stubs,
      plugins: [{
        install() {
          useUserStore().me = { permission }
        }
      }]
    },
  })
}

describe('FileUrlDialog', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('checks the URL with Enter but not while an input method composes', () => {
    let update

    mountDialog().then(({ wrapper }) => {
      update = cy.stub(wrapper.findComponent(FileUrlDialog).vm, 'update')
    })

    cy.get('.v-dialog input').type('https://example.com/a.jpg')
      .trigger('keydown', { eventConstructor: 'KeyboardEvent', key: 'Enter', isComposing: true })
    cy.get('.v-dialog input').trigger('keyup', { eventConstructor: 'KeyboardEvent', key: 'Enter', keyCode: 13 })
    cy.then(() => expect(update).not.to.have.been.called)

    cy.get('.v-dialog input').type('{enter}')
    cy.then(() => expect(update).to.have.been.calledOnce)
  })

  it('renders the dialog when modelValue is true', () => {
    mountDialog()
    cy.get('.v-dialog').should('exist')
  })

  it('shows "Add files from URLs" as the title for multiple files', () => {
    mountDialog({ multiple: true })
    cy.contains('Add files from URLs').should('exist')
  })

  it('shows "Add file from URL" as the title for a single file', () => {
    mountDialog()
    cy.contains('Add file from URL').should('exist')
    cy.contains('Add files from URLs').should('not.exist')
  })

  it('denies adding files without permission', () => {
    mountDialog({}, {}).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      const denied = cy.stub(useMessageStore(), 'denied')

      vm.items = { 'https://example.com/a.jpg': { path: 'https://example.com/a.jpg', name: 'a.jpg' } }
      vm.add()

      expect(denied).to.have.been.calledOnce
      expect(vm.loading).to.equal(false)
    })
  })

  it('renders a close button', () => {
    mountDialog()
    cy.get('button[aria-label="Close"]').should('exist')
  })

  it('emits close without files when close is clicked', () => {
    const onClose = cy.spy().as('close')
    mountDialog({ onClose })
    cy.get('button[aria-label="Close"]').click({ force: true })
    cy.get('@close').should('have.been.calledOnceWith', false)
  })

  it('closes with the pending files if dismissed while they are created', () => {
    let resolve
    cy.stub(apolloClient, 'mutate').returns(new Promise((done) => (resolve = done)))

    mountDialog().then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      vm.items = { file: { name: 'document.pdf', path: 'https://example.com/document.pdf' } }
      vm.add()
    })

    cy.get('button[aria-label="Close"]').click({ force: true }).then(() => {
      const emitted = Cypress.vueWrapper.findComponent(FileUrlDialog).emitted('close')
      const [pending] = emitted[0]

      expect(pending).to.be.instanceOf(Promise)
      resolve({ data: { addFile: { id: '1', disk: 'public', name: 'document.pdf', path: 'cms/test/file/document.pdf', previews: '{}' } } })
      return pending
    }).then((items) => {
      expect(items.map((item) => item.id)).to.deep.equal(['1'])
    })
  })

  it('renders a text field for single URL input by default', () => {
    mountDialog()
    cy.get('.v-text-field').should('exist')
    cy.get('.v-textarea').should('not.exist')
  })

  it('renders a textarea for multiple URL input', () => {
    mountDialog({ multiple: true })
    cy.get('textarea').should('exist')
  })

  it('shows placeholder text for single mode', () => {
    mountDialog()
    cy.get('input').should('have.attr', 'placeholder', 'Enter URL')
  })

  it('shows placeholder text for multiple mode', () => {
    mountDialog({ multiple: true })
    cy.get('textarea').should('have.attr', 'placeholder', 'Enter one URL per line')
  })

  it('does not show add button when no items are validated', () => {
    mountDialog()
    cy.contains('.v-btn', 'Add file').should('not.exist')
  })

  it('creates URL files directly on the selected disk', () => {
    const onClose = cy.spy()
    const mutate = cy.stub(apolloClient, 'mutate').resolves({
      data: {
        addFile: {
          id: '1',
          disk: 'private',
          name: 'document.pdf',
          path: 'cms/test/file/document.pdf',
          previews: '{}',
        },
      },
    })

    mountDialog({ disk: 'private', onClose }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      vm.items = {
        file: {
          name: 'document.pdf',
          path: 'https://example.com/document.pdf',
        },
      }

      return vm.add().then(() => {
        expect(onClose).to.have.been.calledOnce
        expect(onClose.firstCall.args[0][0]).to.include({
          id: '1',
          path: 'cms/test/file/document.pdf',
        })
      })
    })

    cy.wrap(mutate).should('have.been.calledOnce')
    cy.wrap(mutate).should((stub) => {
      expect(stub.firstCall.args[0].variables).to.deep.equal({
        disk: 'private',
        input: {
          name: 'document.pdf',
          path: 'https://example.com/document.pdf',
        },
      })
    })
  })

  it('ignores further adds while the files are created', () => {
    const onClose = cy.spy()
    const mutate = cy.stub(apolloClient, 'mutate')
    let resolve

    mutate.onFirstCall().returns(new Promise((done) => (resolve = done)))

    mountDialog({ onClose }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      vm.items = {
        file: { name: 'document.pdf', path: 'https://example.com/document.pdf' },
      }

      const promise = vm.add()
      expect(vm.add()).to.equal(undefined)
      expect(mutate).to.have.been.calledOnce

      resolve({
        data: {
          addFile: { id: '1', disk: 'public', name: 'document.pdf', path: 'cms/test/file/document.pdf', previews: '{}' },
        },
      })

      return promise.then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(onClose).to.have.been.calledOnce
      })
    })
  })

  it('shows the add button as loading while the files are created', () => {
    mountDialog().then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      vm.items = { file: { name: 'document.pdf', path: 'https://example.com/document.pdf' } }
      vm.loading = true
    })

    cy.get('[data-confirm]').should('have.class', 'v-btn--loading')
  })

  it('keeps loading until all requests settle and excludes failed imports', () => {
    const onClose = cy.spy()
    const mutate = cy.stub(apolloClient, 'mutate')
    let resolve

    mutate.onFirstCall().returns(new Promise((done) => (resolve = done)))
    mutate.onSecondCall().rejects(new Error('Import failed'))

    mountDialog({ multiple: true, onClose }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      vm.items = {
        first: { name: 'first.jpg', path: 'https://example.com/first.jpg' },
        second: { name: 'second.jpg', path: 'https://example.com/second.jpg' },
      }

      const promise = vm.add()
      expect(vm.loading).to.equal(true)

      resolve({
        data: {
          addFile: {
            id: '1',
            disk: 'public',
            name: 'first.jpg',
            path: 'cms/test/file/first.jpg',
            previews: '{}',
          },
        },
      })

      return promise.then(() => {
        expect(vm.loading).to.equal(false)
        expect(onClose).to.have.been.calledOnce
        expect(onClose.firstCall.args[0].map((item) => item.id)).to.deep.equal(['1'])
      })
    })
  })

  it('resets previous errors when the URLs are checked again', () => {
    mountDialog({ multiple: true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm

      vm.input = 'https://example.com/' + 'a'.repeat(300)
      vm.update()
      expect(vm.errors).to.have.length(1)

      vm.input = ''
      vm.update()
      expect(vm.errors).to.have.length(0)
    })
  })

  it('names the ignored lines and checks the valid URLs nevertheless', () => {
    mountDialog({ multiple: true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      const fetch = cy.stub(window, 'fetch').resolves(new Response(null, { status: 404 }))

      vm.app.urlproxy = '/proxy?url=_url_'
      vm.input = 'example.com/a.jpg\n\nhttps://example.com/b.jpg\nftp://example.com/c.jpg'
      vm.update()

      expect(vm.errors).to.deep.equal(['Ignored invalid URLs: example.com/a.jpg, ftp://example.com/c.jpg'])
      expect(fetch).to.have.been.calledOnceWith('/proxy?url=' + encodeURIComponent('https://example.com/b.jpg'))
    })
  })

  it('only shows the ignored lines if there is no valid URL', () => {
    mountDialog({ multiple: true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      const fetch = cy.stub(window, 'fetch')

      vm.input = 'example.com/a.jpg'
      vm.update()

      expect(vm.errors).to.deep.equal(['Ignored invalid URLs: example.com/a.jpg'])
      expect(fetch).not.to.have.been.called
    })
  })

  it('keeps the ignored lines when a file type error follows', () => {
    mountDialog({ multiple: true, mime: 'image/' }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileUrlDialog).vm
      cy.stub(window, 'fetch').resolves(new Response(null, { headers: { 'Content-Type': 'text/html' } }))

      vm.app.urlproxy = '/proxy?url=_url_'
      vm.input = 'invalid\nhttps://example.com/b.jpg'
      vm.update()
    })

    cy.get('.v-messages').should('contain', 'Ignored invalid URLs: invalid')
    cy.get('.v-messages').should('contain', 'At least one file is not of type "image/*"')
  })

  it('loads the image preview without referrer', () => {
    mountDialog().then(({ wrapper }) => {
      wrapper.findComponent(FileUrlDialog).vm.items = {
        'https://example.com/a.jpg': { path: 'https://example.com/a.jpg', mime: 'image/jpeg', name: 'a.jpg', size: 1 }
      }
    })

    cy.get('.item-preview img').should('have.attr', 'referrerpolicy', 'no-referrer')
  })
})
