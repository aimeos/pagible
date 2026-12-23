import { h, reactive, ref } from 'vue'
import FileImageToolbar from '../../../js/components/FileImageToolbar.vue'
import CmsModal from '../../../js/components/Modal.vue'
import { dismiss, modal } from '../../../js/modal'
import { useUserStore } from '../../../js/stores'
import '../../../js/assets/base.css'

const ACTIONS = [
  'aspect', 'clear', 'crop', 'download', 'erase', 'flip', 'inpaint', 'isolate',
  'monochrome', 'repaint', 'replace', 'rotate', 'uncrop', 'upscale', 'use'
]

// the toolbar emits the actions of the editor, the dialogs are rendered by the modal host
function mountToolbar(props = {}, perms = {}, shown = ref(true)) {
  const attrs = reactive({
    busy: false, images: [], item: { id: '1', path: 'files/photo.jpg' }, loading: {},
    selected: false, width: 800, height: 600, ...props
  })
  ACTIONS.forEach((name) => (attrs['on' + name[0].toUpperCase() + name.slice(1)] = cy.stub().as(name)))

  return cy.mount({ render: () => [shown.value ? h(FileImageToolbar, attrs) : null, h(CmsModal)] }).then(({ wrapper }) => {
    useUserStore().me = { permission: perms }
    return wrapper.findComponent(FileImageToolbar)
  })
}

describe('FileImageToolbar', () => {
  it('emits the actions of the editor', () => {
    mountToolbar().then(() => {
      cy.get('.btn-rotate-cw').click()
      cy.get('.btn-flip-h').click()
      cy.get('@rotate').should('have.been.calledOnceWith', 90)
      cy.get('@flip').should('have.been.calledOnceWith', 'X')
    })
  })

  it('repaints the image with the prompt of the edit dialog', () => {
    mountToolbar({}, { 'image:repaint': true }).then(() => {
      cy.get('.toolbar button[title="Edit image"]').click()
      cy.get('.v-dialog textarea').first().type('make the sky blue', { force: true })
      cy.get('.v-dialog .v-card-actions .v-btn').click({ force: true })
      cy.get('@repaint').should('have.been.calledOnceWith', 'make the sky blue')
    })
  })

  it('inpaints the selected area with the prompt of the edit dialog', () => {
    mountToolbar({ selected: true }, { 'image:inpaint': true }).then(() => {
      cy.get('.toolbar button[title="Edit image"]').click()
      cy.get('.v-dialog textarea').first().type('add a bird', { force: true })
      cy.get('.v-dialog .v-card-actions .v-btn').click({ force: true })
      cy.get('@inpaint').should('have.been.calledOnceWith', 'add a bird')
      cy.get('@repaint').should('not.have.been.called')
    })
  })

  it('uncrops the image with the sizes of the expand dialog', () => {
    mountToolbar({}, { 'image:uncrop': true }).then(() => {
      cy.get('.btn-expand').click()
      cy.get('.uncrop input').first().type('10', { force: true })
      cy.get('.v-dialog .v-card-actions .v-btn').click({ force: true })
      cy.get('@uncrop').should((stub) => expect(stub.firstCall.args[0]).to.include({ top: 10, right: 0 }))
    })
  })

  it('shows the last entered values again but not after dismissing', () => {
    mountToolbar({}, { 'image:repaint': true, 'image:uncrop': true }).then(() => {
      cy.get('.toolbar button[title="Edit image"]').click()
      cy.get('.v-dialog textarea').first().type('make the sky blue', { force: true })
      cy.get('.v-dialog .v-card-actions .v-btn').click({ force: true })
      cy.get('.v-dialog:visible').should('not.exist')

      cy.get('.toolbar button[title="Edit image"]').click()
      cy.get('.v-dialog textarea').first().should('have.value', 'make the sky blue')
      cy.then(() => dismiss())
      cy.get('.v-dialog:visible').should('not.exist')

      cy.get('.btn-expand').click()
      cy.then(() => {
        expect(modal.props.sizes).to.deep.equal({})
        dismiss()
      })
      cy.get('@repaint').should('have.been.calledOnce')
      cy.get('@uncrop').should('not.have.been.called')
    })
  })

  it('closes its open dialog when unmounted', () => {
    const shown = ref(true)

    mountToolbar({}, { 'image:repaint': true }, shown).then(() => {
      cy.get('.toolbar button[title="Edit image"]').click()
      cy.then(() => {
        expect(modal.show).to.equal(true)
        shown.value = false
      })
      cy.get('.toolbar').should('not.exist')
      cy.then(() => expect(modal.show).to.equal(false))
    })
  })

  it('does not report a ratio before the image dimensions are known', () => {
    mountToolbar({ width: 0, height: 0 }).then((wrapper) => {
      expect(Number.isNaN(wrapper.vm.aspects[0][1])).to.equal(true)
    })
  })

  it('limits the upscale factors to the maximum size', () => {
    mountToolbar({ width: 1000, height: 500 }, { 'image:upscale': true }).then((wrapper) => {
      expect(wrapper.vm.factors).to.deep.equal([4, 2])
    })
  })

  it('toggles setting the focal point and removes it outside of the focus mode', () => {
    const attrs = { focus: [30, 60], 'onUpdate:focus': cy.stub().as('focus'), onFocusing: cy.stub().as('focusing') }

    mountToolbar(attrs).then(() => {
      cy.get('.btn-focus').click()
      cy.get('.btn-focus-remove').click()
      cy.get('@focusing').should('have.been.calledOnceWith', true)
      cy.get('@focus').should('have.been.calledOnceWith', null)
    })
  })

  it('disables setting the focal point while busy', () => {
    mountToolbar({ busy: true }).then(() => {
      cy.get('.btn-focus').should('be.disabled')
    })
  })

  it('hides the remove button without focal point', () => {
    mountToolbar({ focusing: true }).then(() => {
      cy.get('.btn-focus').should('exist')
      cy.get('.btn-focus-remove').should('not.exist')
    })
  })
})
