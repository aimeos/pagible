import { h } from 'vue'
import DictateButton from '../../../js/components/DictateButton.vue'
import FileAiDialog from '../../../js/components/FileAiDialog.vue'
import { apolloClient } from '../../../js/graphql'
import { useUserStore } from '../../../js/stores'

const stubs = {
  FileListItems: {
    render: () => h('div', { class: 'file-list-stub' }),
    methods: { invalidate() {} },
  },
}

function mountDialog(props = {}, perms = {}, apollo = {}) {
  return cy.mount(FileAiDialog, {
    props: {
      modelValue: true,
      ...props,
    },
    global: {
      stubs,
      mocks: {
        $apollo: {
          mutate: () => Promise.resolve({ data: {} }),
          ...apollo,
        },
      },
    },
  }).then(() => {
    const user = useUserStore()
    user.me = { permission: perms }
  })
}

describe('FileAiDialog', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('renders the dialog when modelValue is true', () => {
    mountDialog()
    cy.get('.v-dialog').should('exist')
  })

  it('shows "Create image" as the title', () => {
    mountDialog()
    cy.contains('Create image').should('exist')
  })

  it('renders a close button', () => {
    mountDialog()
    cy.get('button[aria-label="Close"]').should('exist')
  })

  it('emits close without files when close is clicked', () => {
    const onClose = cy.spy().as('close')
    cy.mount(FileAiDialog, {
      props: { modelValue: true, onClose },
      global: { stubs },
    })
    cy.get('button[aria-label="Close"]').click()
    cy.get('@close').should('have.been.calledOnceWith', false)
  })

  it('closes with the pending upload if dismissed while uploading', () => {
    let resolve
    cy.stub(apolloClient, 'mutate').returns(new Promise((res) => (resolve = res)))

    mountDialog({}, { 'file:add': true }).then(({ wrapper }) => {
      const dialog = wrapper.findComponent(FileAiDialog)
      const item = { blob: new Blob(['image'], { type: 'image/png' }), mime: 'image/png', name: 'Image', path: 'blob:generated' }

      // only images still in the list are used after uploading
      dialog.vm.items.push(item)
      dialog.vm.add(item)
    })

    // the image list and loading card can cover the toolbar in the small test viewport
    cy.get('button[aria-label="Close"]').click({ force: true }).then(() => {
      const dialog = Cypress.vueWrapper.findComponent(FileAiDialog)
      const [pending] = dialog.emitted('close')[0]

      expect(pending).to.be.instanceOf(Promise)
      resolve({ data: { addFile: { id: '1', path: 'cms/test/file/a.png', previews: '{}' } } })
      return pending
    }).then((items) => {
      expect(items.map((item) => item.id)).to.deep.equal(['1'])
    })
  })

  it('renders a textarea for image description', () => {
    mountDialog()
    cy.get('textarea').should('exist')
  })

  it('renders the "New image" button', () => {
    mountDialog()
    cy.contains('.v-btn', 'New image').should('exist')
  })

  it('disables the "New image" button when textarea is empty', () => {
    mountDialog()
    cy.contains('.v-btn', 'New image').should('be.disabled')
  })

  it('shows dictate button with audio:transcribe permission', () => {
    mountDialog({}, { 'audio:transcribe': true })
    cy.get('button[aria-label="Dictate"]').should('exist')
  })

  it('hides dictate button without audio:transcribe permission', () => {
    mountDialog()
    cy.get('button[aria-label="Dictate"]').should('not.exist')
  })

  it('renders the FileListItems stub for selecting images', () => {
    mountDialog()
    cy.get('.file-list-stub').should('exist')
  })

  it('shows "Select images" heading without tab semantics', () => {
    mountDialog()
    cy.contains('h3', 'Select images').should('exist')
    cy.get('[role="tablist"]').should('not.exist')
  })

  it('stores generated images directly on the selected disk', () => {
    const mutate = cy.stub(apolloClient, 'mutate').resolves({
      data: {
        addFile: {
          id: '1',
          disk: 'private',
          name: 'Generated image',
          path: 'cms/test/file/generated.png',
          previews: '{}',
        },
      },
    })

    mountDialog({ disk: 'private' }, { 'file:add': true }).then(({ wrapper }) => {
      wrapper.findComponent(FileAiDialog).vm.add({
        blob: new Blob(['image'], { type: 'image/png' }),
        mime: 'image/png',
        name: 'Generated image',
        path: 'blob:generated',
      })
    })

    cy.wrap(mutate).should('have.been.calledOnce')
    cy.wrap(mutate).should((stub) => {
      expect(stub.firstCall.args[0].variables.disk).to.equal('private')
      expect(stub.firstCall.args[0].variables.file).to.be.instanceOf(File)
    })
  })

  it('uploads a generated image only once on double clicks', () => {
    const mutate = cy.stub(apolloClient, 'mutate').returns(new Promise(() => {}))

    mountDialog({}, { 'file:add': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm
      const item = { blob: new Blob(['image'], { type: 'image/png' }), mime: 'image/png', name: 'Image', path: 'blob:generated' }

      vm.add(item)
      vm.add(item)

      expect(mutate).to.have.been.calledOnce
    })
  })

  it('denies uploading a generated image without file:add permission', () => {
    const mutate = cy.stub(apolloClient, 'mutate').resolves({ data: {} })

    mountDialog().then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm
      const denied = cy.stub(vm.messages, 'denied')

      vm.add({ blob: new Blob(['image'], { type: 'image/png' }), mime: 'image/png', name: 'Image', path: 'blob:generated' })

      expect(denied).to.have.been.calledOnce
      expect(mutate).not.to.have.been.called
      expect(vm.uploading).to.equal(false)
    })
  })

  it('passes the aspect ratio to the imagine mutation', () => {
    const mutate = cy.stub().resolves({ data: {} })

    mountDialog({ ratio: '16:9' }, { 'image:imagine': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm

      vm.chat = 'a red ball'
      vm.create()

      expect(mutate.firstCall.args[0].variables.ratio).to.equal('16:9')
    })
  })

  it('sends no aspect ratio if the schema ratio is invalid', () => {
    const mutate = cy.stub().resolves({ data: {} })

    mountDialog({ ratio: '16/9' }, { 'image:imagine': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm

      vm.chat = 'a red ball'
      vm.create()

      expect(mutate.firstCall.args[0].variables.ratio).to.equal(null)
    })
  })

  it('drops image responses arriving after the dialog was removed', () => {
    let resolve
    const mutate = cy.stub().returns(new Promise((res) => (resolve = res)))

    mountDialog({}, { 'image:imagine': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm

      vm.chat = 'a red ball'
      vm.create()
      expect(vm.loading).to.equal(true)

      Cypress.vueWrapper.unmount()
      resolve({ data: { imagine: btoa('png') } })

      return new Promise((res) => setTimeout(res, 0)).then(() => {
        expect(vm.items).to.have.length(0)
      })
    })
  })

  it('reports an upload finished after closing the dialog as success', () => {
    cy.stub(apolloClient, 'mutate').resolves({ data: { addFile: { id: '1', path: 'cms/test/file/a.png', previews: '{}' } } })

    mountDialog({}, { 'file:add': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm
      const error = cy.stub(vm.messages, 'error')
      const item = { blob: new Blob(['image'], { type: 'image/png' }), mime: 'image/png', name: 'Image', path: 'blob:generated' }

      vm.items.push(item)
      vm.add(item)
      expect(vm.uploading).to.equal(true)

      cy.wrap(vm).its('uploading').should('equal', false).then(() => {
        expect(error).not.to.have.been.called
        expect(wrapper.findComponent(FileAiDialog).emitted('close')).to.have.length(1)
      })
    })
  })

  it('appends dictated text to the prompt', () => {
    mountDialog().then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm
      vm.chat = 'a red ball'
      // the button gets the new prompt as prop after rendering
      return vm.$nextTick().then(() => {
        wrapper.findComponent(DictateButton).vm.record('blue sky')
        expect(vm.chat).to.equal('a red ball blue sky')
      })
    })
  })

  it('shortens long prompts at a word boundary for the file name', () => {
    mountDialog().then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileAiDialog).vm
      const words = 'word '.repeat(60).trim()

      expect(vm.filename('short prompt')).to.equal('short prompt')
      expect(vm.filename(words).length).to.be.at.most(250)
      expect(vm.filename(words).endsWith('word')).to.equal(true)
      expect(vm.filename('x'.repeat(300))).to.have.length(250)
    })
  })
})

