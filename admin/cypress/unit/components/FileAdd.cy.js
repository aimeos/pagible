import FileAdd, { accepts } from '../../../js/components/FileAdd.vue'
import { close, dialogs, dismiss, modal } from '../../../js/modal'
import { useMessageStore, useUserStore } from '../../../js/stores'

describe('accepts()', () => {
  const file = (name, type) => new File(['x'], name, { type })

  it('accepts all files without a pattern or with wildcards', () => {
    expect(accepts(file('a.bin', ''), '')).to.be.true
    expect(accepts(file('a.bin', ''), '*')).to.be.true
    expect(accepts(file('a.bin', 'application/octet-stream'), '*/*')).to.be.true
  })

  it('matches wildcard MIME types, exact MIME types and extensions', () => {
    expect(accepts(file('a.png', 'image/png'), 'image/*')).to.be.true
    expect(accepts(file('a.mp4', 'video/mp4'), 'image/*, video/*')).to.be.true
    expect(accepts(file('a.mp4', 'video/mp4'), 'image/*')).to.be.false
    expect(accepts(file('a.pdf', 'application/pdf'), 'application/pdf')).to.be.true
    expect(accepts(file('A.PDF', ''), '.pdf')).to.be.true
    expect(accepts(file('a.txt', 'text/plain'), '.pdf,image/*')).to.be.false
  })
})

describe('FileAdd', () => {
  afterEach(() => {
    dismiss()
  })

  const event = (...files) => ({ dataTransfer: { files } })

  function mountAdd(props = {}) {
    return cy
      .mount(FileAdd, {
        props,
        global: {
          plugins: [{
            install() {
              useUserStore().me = { permission: { 'file:add': true, 'file:view': true, 'image:imagine': true } }
            }
          }]
        }
      })
      .then(({ wrapper }) => wrapper.findComponent(FileAdd))
  }

  it('renders the buttons and the drop zone', () => {
    mountAdd({ imagine: true })
    cy.get('button.btn-add').should('exist')
    cy.get('button.btn-add-url').should('exist')
    cy.get('button.btn-create').should('exist')
    cy.get('button.btn-upload').should('exist')
    cy.get('.dropzone').should('exist')
  })

  it('hides the URL and upload buttons and the drop zone without the permission to add files', () => {
    cy.mount(FileAdd, {
      global: {
        plugins: [{
          install() {
            useUserStore().me = { permission: { 'file:view': true } }
          }
        }]
      }
    })
    cy.get('button.btn-add').should('exist')
    cy.get('button.btn-add-url').should('not.exist')
    cy.get('button.btn-upload').should('not.exist')
    cy.get('.dropzone').should('not.exist')
  })

  it('hides the drop zone and the create button if disabled', () => {
    mountAdd({ dropzone: false })
    cy.get('button.btn-create').should('not.exist')
    cy.get('.dropzone').should('not.exist')
  })

  it('emits only the accepted files if multiple', () => {
    mountAdd({ accept: 'image/*', multiple: true }).then((wrapper) => {
      const error = cy.stub(useMessageStore(), 'add')
      const png = new File(['x'], 'a.png', { type: 'image/png' })

      wrapper.vm.drop(event(png, new File(['x'], 'a.pdf', { type: 'application/pdf' })))

      expect(wrapper.vm.dragging).to.be.false
      expect(wrapper.emitted('upload')).to.deep.equal([[[png]]])
      expect(error).to.have.been.calledWith('Unsupported file type', 'error')
    })
  })

  it('emits the first accepted file', () => {
    mountAdd({ accept: 'audio/*' }).then((wrapper) => {
      const error = cy.stub(useMessageStore(), 'add')
      const mp3 = new File(['x'], 'a.mp3', { type: 'audio/mpeg' })

      wrapper.vm.drop(event(mp3))

      expect(wrapper.emitted('upload')).to.deep.equal([[mp3]])
      expect(error).not.to.have.been.called
    })
  })

  it('does not emit rejected files', () => {
    mountAdd({ accept: 'video/*' }).then((wrapper) => {
      const error = cy.stub(useMessageStore(), 'add')

      wrapper.vm.drop(event(new File(['x'], 'a.png', { type: 'image/png' })))

      expect(wrapper.emitted('upload')).to.be.undefined
      expect(error).to.have.been.calledOnce
    })
  })

  it('shows only the denied message when dropping without the permission to add files', () => {
    mountAdd({ accept: 'image/*' }).then((wrapper) => {
      useUserStore().me = { permission: { 'file:view': true } }
      const error = cy.stub(useMessageStore(), 'add')

      wrapper.vm.drop(event(new File(['x'], 'a.pdf', { type: 'application/pdf' })))

      expect(wrapper.emitted('upload')).to.be.undefined
      expect(error).to.have.been.calledOnceWith('Permission denied', 'error')
    })
  })

  it('does not open the dialogs without their permissions', () => {
    mountAdd().then((wrapper) => {
      useUserStore().me = { permission: {} }
      const error = cy.stub(useMessageStore(), 'add')

      wrapper.vm.open(wrapper.vm.FileDialog, {})
      wrapper.vm.open(wrapper.vm.FileUrlDialog, {})
      wrapper.vm.open(wrapper.vm.FileAiDialog, {})

      expect(dialogs).to.have.length(0)
      expect(error).to.have.been.calledThrice
    })
  })

  it('opens the dialogs by the modal host with the page language', () => {
    cy.mount(FileAdd, {
      props: { disk: 'private', grid: true, imagine: true, mime: 'image/', multiple: true },
      global: {
        provide: { pageLang: () => 'de' },
        plugins: [{
          install() {
            useUserStore().me = { permission: { 'file:add': true, 'file:view': true, 'image:imagine': true } }
          }
        }]
      },
    }).then(async ({ wrapper }) => {
      await wrapper.find('.btn-add-url').trigger('click')
      expect(modal.props).to.deep.equal({ disk: 'private', lang: 'de', mime: 'image/', multiple: true })
      close()

      await wrapper.find('.btn-create').trigger('click')
      expect(modal.props).to.deep.include({ disk: 'private', lang: 'de' })
      close()

      await wrapper.find('.btn-add').trigger('click')
      expect(modal.props).to.deep.equal({ filter: {}, grid: true })
      close()
    })
  })

  it('emits the files chosen in the dialog', () => {
    mountAdd().then((wrapper) => {
      wrapper.find('.btn-add').trigger('click')
      expect(dialogs).to.have.length(1)
      close([{ id: '1' }])

      cy.wrap(wrapper.vm).should((vm) => expect(vm.dialog).to.equal(null)).then(() => {
        expect(wrapper.emitted('select')).to.deep.equal([[[{ id: '1' }]]])
      })
    })
  })

  it('does not emit if the dialog is closed without files', () => {
    mountAdd().then((wrapper) => {
      wrapper.find('.btn-add-url').trigger('click')
      close(false)

      cy.wrap(wrapper.vm).should((vm) => expect(vm.dialog).to.equal(null)).then(() => {
        expect(wrapper.emitted('select')).to.be.undefined
      })
    })
  })

  it('closes its open dialog when unmounted', () => {
    mountAdd().then((wrapper) => {
      wrapper.find('.btn-add').trigger('click')
      expect(modal.show).to.equal(true)

      Cypress.vueWrapper.unmount()
      expect(modal.show).to.equal(false)
    })
  })
})
