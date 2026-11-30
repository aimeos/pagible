import FileDialog from '../../../js/components/FileDialog.vue'

const stubs = {
  FileListItems: { template: '<div class="file-list-stub" />' },
}

function mountDialog(props = {}) {
  return cy.mount(FileDialog, {
    props: {
      modelValue: true,
      ...props,
    },
    global: { stubs },
  })
}

describe('FileDialog', () => {
  beforeEach(() => {
    cy.on('uncaught:exception', () => false)
  })

  it('renders the dialog when modelValue is true', () => {
    mountDialog()
    cy.get('.v-dialog').should('exist')
  })

  it('shows "Media" as the title', () => {
    mountDialog()
    cy.contains('Media').should('exist')
  })

  it('renders a close button', () => {
    mountDialog()
    cy.get('button[aria-label="Close"]').should('exist')
  })

  it('emits update:modelValue when close is clicked', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(FileDialog, {
      props: { modelValue: true, 'onUpdate:modelValue': onUpdate },
      global: { stubs },
    })
    cy.get('button[aria-label="Close"]').click()
    cy.get('@update').should('have.been.calledWith', false)
  })

  it('also emits close with the chosen files for the modal host', () => {
    const onAdd = cy.spy()
    const onClose = cy.spy()

    mountDialog({ onAdd, onClose }).then(({ wrapper }) => {
      wrapper.findComponent(FileDialog).vm.add([{ id: '1' }])
      expect(onAdd).to.have.been.calledOnceWith([{ id: '1' }])
      expect(onClose).to.have.been.calledOnceWith([{ id: '1' }])
    })
  })

  it('renders the FileListItems stub', () => {
    mountDialog()
    cy.get('.file-list-stub').should('exist')
  })
})
