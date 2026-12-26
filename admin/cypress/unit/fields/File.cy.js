import { h, ref } from 'vue'
import FileField from '../../../js/fields/File.vue'
import { apolloClient } from '../../../js/graphql'
import { useUserStore } from '../../../js/stores'

const fileAsset = {
  disk: 'public',
  id: '1',
  name: 'document.pdf',
  path: '/files/document.pdf',
  mime: 'application/pdf',
  editor: 'admin',
  updated_at: '2024-01-01T00:00:00Z',
  description: { en: 'Test document' },
  previews: {}
}

function mountFile(props = {}, perms = {}, apollo = {}, edit = null) {
  const { assets, ...rest } = props

  // the file helpers use the shared Apollo client
  cy.stub(apolloClient, 'query').callsFake(apollo.query ?? (() => Promise.resolve({ data: {} })))
  cy.stub(apolloClient, 'mutate').callsFake(apollo.mutate ?? (() => Promise.resolve({ data: {} })))
  cy.stub(apolloClient.cache, 'evict')
  cy.stub(apolloClient.cache, 'gc')

  return cy
    .mount(FileField, {
      props: { config: {}, ...rest },
      global: {
        provide: { edit: assets ? { assets, addAssets: cy.stub(), ...edit } : edit },
        // the user is known before the fields are shown
        plugins: [{ install: () => (useUserStore().me = { permission: { 'file:add': true, ...perms } }) }],
      }
    })
}

describe('File', () => {
  it('renders the file container', () => {
    mountFile()
    cy.get('.files').should('exist')
  })

  it('shows upload and URL buttons when no file is loaded', () => {
    // adding files from URLs needs file:view to show the added files
    mountFile({}, { 'file:view': true })
    cy.get('button.btn-upload').should('exist')
    cy.get('button.btn-add-url').should('exist')
  })

  it('offers public-by-default page access protection', () => {
    mountFile({}, { 'file:relocate': true }).then(({ wrapper }) => {
      expect(wrapper.findComponent(FileField).vm.protect).to.equal(false)
    })
    cy.contains('Protect access').should('exist')
  })

  it('hides page access protection without file:relocate permission', () => {
    mountFile({ label: 'Download' })

    cy.get('.field-name').should('contain', 'Download')
    cy.get('.protect').should('not.exist')
    cy.contains('Protect access').should('not.exist')
  })

  it('places protection after the field name in the field label', () => {
    mountFile({ label: 'Download' }, { 'file:relocate': true })

    cy.get('.field-protect.label').within(() => {
      cy.get('.field-name').should('contain', 'Download')
      cy.get('.protect').should('contain', 'Protect access')
    })
    cy.get('.field-name').should('have.css', 'flex-basis', '50%')
    cy.get('.protect').should('have.css', 'justify-content', 'flex-end')
    cy.get('.protect > .protect-label + .v-switch').should('exist')
  })

  it('shows a lock before the label for protected files', () => {
    mountFile({
      label: 'Download',
      modelValue: { id: '1', type: 'file' },
      assets: { 1: { ...fileAsset, disk: 'private' } }
    })

    cy.get('.field-label > .field-lock + span').should('contain', 'Download')
  })

  it('keeps the protection switch mounted and shows its loader while loading', () => {
    mountFile({}, { 'file:relocate': true }).then(({ wrapper }) => {
      cy.get('.protect .v-switch input').focus().then(() => {
        wrapper.findComponent(FileField).vm.protecting = true
      })
    })

    cy.get('.protect').should('contain', 'Protect access')
    cy.get('.protect .v-switch .v-progress-circular').should('exist')
    cy.get('.protect .v-switch input').should('be.focused')
  })

  it('relocates an existing file when protection is enabled', () => {
    const mutate = cy.stub().resolves({
      data: {
        relocateFile: [
          {
            id: fileAsset.id,
            disk: 'private',
            editor: 'admin',
            updated_at: '2024-01-02T00:00:00Z'
          }
        ]
      }
    })

    mountFile(
      {
        modelValue: { id: '1', type: 'file' },
        assets: { 1: fileAsset }
      },
      { 'file:relocate': true },
      { mutate }
    ).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileField).vm

      return vm.setProtect(true).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: ['1'],
          disk: 'private'
        })
        expect(vm.file.disk).to.equal('private')
        expect(vm.file.path).to.equal(fileAsset.path)
        expect(vm.file.previews).to.deep.equal(fileAsset.previews)
      })
    })
  })

  it('shows "Add file" button when user has file:view permission', () => {
    mountFile({}, { 'file:view': true })
    cy.get('button.btn-add').should('exist')
  })

  it('hides "Add file" button without file:view permission', () => {
    mountFile()
    cy.get('button.btn-add').should('not.exist')
  })

  it('shows file name when loaded via assets', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    })
    cy.contains('document.pdf').should('exist')
  })

  it('shows the file of a value replaced from outside', () => {
    const other = { ...fileAsset, id: '2', name: 'other.pdf', path: '/files/other.pdf' }
    const value = ref({ id: '1', type: 'file' })
    const onUpdate = cy.spy().as('update')
    const Host = {
      render: () => h(FileField, { modelValue: value.value, config: {}, 'onUpdate:modelValue': onUpdate })
    }

    cy.mount(Host, { global: { provide: { edit: { assets: { 1: fileAsset, 2: other }, addAssets: cy.stub() } } } })
    cy.then(() => { useUserStore().me = { permission: { 'file:add': true } } })
    cy.contains('document.pdf').should('exist')
    cy.then(() => { value.value = { id: '2', type: 'file' } })
    cy.contains('other.pdf').should('exist')
    cy.contains('document.pdf').should('not.exist')
    cy.then(() => { value.value = null })
    cy.contains('other.pdf').should('not.exist')
    cy.get('button.btn-upload').should('exist')
    cy.get('@update').should('not.have.been.called')
  })

  it('uses a native button for the editable preview', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    })

    cy.get('.file').should('not.have.attr', 'role')
    cy.get('button.file-preview').should('have.attr', 'aria-label', 'Edit document.pdf')
  })

  it('opens the file from the preview with file:view permission only', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    }).then(({ wrapper }) => {
      cy.stub(wrapper.findComponent(FileField).vm.$.proxy, 'open').as('open')
    })

    cy.get('button.file-preview').should('be.disabled')
    cy.then(() => {
      useUserStore().me = { permission: { 'file:add': true, 'file:view': true } }
    })
    cy.get('button.file-preview').should('not.be.disabled').click()
    cy.get('@open').should('have.been.calledOnce')
  })

  it('registers the selected file in the assets of the detail view', () => {
    const addAssets = cy.spy()
    const onUpdate = cy.spy()

    mountFile({ 'onUpdate:modelValue': onUpdate }, {}, {}, { addAssets }).then(({ wrapper }) => {
      wrapper.findComponent(FileField).vm.select([fileAsset])

      expect(addAssets).to.have.been.calledOnceWith(fileAsset)
      expect(onUpdate).to.have.been.calledOnceWith({ id: fileAsset.id, type: 'file' })
    })
  })

  it('selects files without the edit context of a detail view', () => {
    const onUpdate = cy.spy()

    mountFile({ 'onUpdate:modelValue': onUpdate }, {}, {}, {}).then(({ wrapper }) => {
      wrapper.findComponent(FileField).vm.select([fileAsset])

      expect(onUpdate).to.have.been.calledOnceWith({ id: fileAsset.id, type: 'file' })
    })
  })

  it('does not mutate the selected files array', () => {
    mountFile().then(({ wrapper }) => {
      const items = [fileAsset]

      wrapper.findComponent(FileField).vm.select(items)

      expect(items).to.deep.equal([fileAsset])
    })
  })

  it('releases a failed upload preview', () => {
    const createObjectURL = cy.stub(URL, 'createObjectURL').returns('blob:upload')
    const revokeObjectURL = cy.stub(URL, 'revokeObjectURL')
    const mutate = cy.stub().rejects(new Error('Upload failed'))

    mountFile({}, { 'file:add': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileField).vm
      const file = new File(['content'], 'document.pdf', { type: 'application/pdf' })

      return vm.add(file).then(() => {
        expect(createObjectURL).to.have.been.calledOnceWith(file)
        expect(revokeObjectURL).to.have.been.calledOnceWith('blob:upload')
        expect(vm.file).to.deep.equal({})
      })
    })
  })

  it('shows the previous file again after a failed replacement upload', () => {
    cy.stub(URL, 'createObjectURL').returns('blob:upload')
    cy.stub(URL, 'revokeObjectURL')
    const mutate = cy.stub().rejects(new Error('Upload failed'))

    mountFile({ modelValue: { id: '1', type: 'file' }, assets: { '1': fileAsset } }, { 'file:add': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileField).vm

      return vm.add(new File(['content'], 'other.pdf', { type: 'application/pdf' })).then(() => {
        expect(vm.file).to.equal(vm.assets['1'])
      })
    })

    cy.contains('document.pdf').should('exist')
  })

  it('shows the upload progress and ignores further uploads meanwhile', () => {
    cy.stub(URL, 'createObjectURL').returns('blob:upload')
    cy.stub(URL, 'revokeObjectURL')
    const mutate = cy.stub().returns(new Promise(() => {}))

    mountFile({}, { 'file:add': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(FileField).vm

      vm.add(new File(['content'], 'document.pdf', { type: 'application/pdf' }))
      expect(vm.add(new File(['other'], 'other.pdf', { type: 'application/pdf' }))).to.equal(undefined)
      expect(vm.add(null)).to.equal(undefined)
      expect(mutate).to.have.been.calledOnce
    })

    cy.get('.file .v-progress-linear').should('exist')
    cy.get('.meta').should('not.exist')
  })

  it('shows file metadata when file is present', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    })
    cy.get('.meta').should('exist')
    cy.contains('application/pdf').should('exist')
    cy.contains('admin').should('exist')
  })

  it('keeps paired columns at least 360px wide and fills the row when wrapped', () => {
    cy.viewport(1200, 800)
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    })

    cy.get('.field-columns').invoke('css', 'width', '800px')
    cy.get('.field-columns > .v-col').then(($columns) => {
      const first = $columns[0].getBoundingClientRect()
      const second = $columns[1].getBoundingClientRect()

      expect(first.top).to.equal(second.top)
      expect(first.width).to.be.at.least(360)
      expect(second.width).to.be.at.least(360)
    })

    cy.get('.field-columns').invoke('css', 'width', '700px')
    cy.get('.field-columns').then(($row) => {
      const row = $row[0].getBoundingClientRect()
      const columns = $row[0].querySelectorAll(':scope > .v-col')
      const first = columns[0].getBoundingClientRect()
      const second = columns[1].getBoundingClientRect()

      expect(second.top).to.be.greaterThan(first.top)
      expect(first.width).to.equal(row.width)
      expect(second.width).to.equal(row.width)
    })
  })

  it('shows file description from first locale', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    })
    cy.contains('Test document').should('exist')
  })

  it('hides action buttons in readonly mode when no file', () => {
    mountFile({ readonly: true })
    cy.get('button.btn-upload').should('not.exist')
    cy.get('button.btn-add-url').should('not.exist')
  })

  it('adds readonly class in readonly mode', () => {
    mountFile({ readonly: true })
    cy.get('.files').should('have.class', 'readonly')
  })

  it('hides overlay menu in readonly mode when file is present', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset },
      readonly: true
    })
    cy.get('.btn-overlay').should('not.exist')
  })

  it('emits error:true when config.required and no file', () => {
    const onError = cy.spy().as('error')
    mountFile({ config: { required: true }, onError })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when config.required and file is present', () => {
    const onError = cy.spy().as('error')
    mountFile({
      config: { required: true },
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset },
      onError
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:false when not required and no file', () => {
    const onError = cy.spy().as('error')
    mountFile({ config: {}, onError })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('keeps required files the user may not see', () => {
    const onError = cy.spy().as('error')
    const onUpdate = cy.spy().as('update')

    mountFile({ assets: {}, modelValue: { id: '9', type: 'file' }, config: { type: 'image', required: true }, onError, 'onUpdate:modelValue': onUpdate })
    cy.get('@error').should('have.been.called').its('lastCall').should('have.been.calledWith', false)
    cy.get('.file-preview').should('be.disabled').and('contain', 'File').and('have.attr', 'aria-label', 'Edit File').find('.v-icon').should('exist')
    cy.get('.btn-upload').should('not.exist')
    cy.get('@update').should('not.have.been.called').then(() => {
      Cypress.vueWrapper.findComponent(FileField).vm.remove()
      expect(onUpdate).to.have.been.calledWith(null)
    })
    cy.get('@error').its('lastCall').should('have.been.calledWith', true)
  })

  it('does not change the protection of files the user may not see', () => {
    const addAssets = cy.stub()
    const mutate = cy.stub()

    mountFile({ assets: {}, modelValue: { id: '9', type: 'file' } }, { 'file:relocate': true }, { mutate }, { addAssets })
    cy.get('.protect input').should('be.disabled').then(async () => {
      const vm = Cypress.vueWrapper.findComponent(FileField).vm

      await vm.setProtect(true)
      await vm.setProtect(false)
      expect(mutate).not.to.have.been.called
      expect(addAssets).not.to.have.been.called
      expect(vm.protect).to.equal(false)
    })
  })

  it('reports required files which are missing if the user may see files', () => {
    const onError = cy.spy().as('error')

    mountFile({ assets: {}, modelValue: { id: '9', type: 'file' }, config: { required: true }, onError }, { 'file:view': true })
    cy.get('@error').its('lastCall').should('have.been.calledWith', true)
  })

  it('shows the file icon when file is loaded', () => {
    mountFile({
      modelValue: { id: '1', type: 'file' },
      assets: { 1: fileAsset }
    })
    cy.get('.file-preview .v-icon').should('exist')
  })
})

describe('File aliases', () => {
  const image = { ...fileAsset, id: '1', name: 'photo.jpg', path: 'files/photo.jpg', mime: 'image/jpeg', previews: { 500: 'files/photo-500.jpg' } }
  const audio = { ...fileAsset, id: '2', name: 'recording.mp3', path: 'files/recording.mp3', mime: 'audio/mpeg' }
  const video = { ...fileAsset, id: '3', name: 'clip.mp4', path: 'files/clip.mp4', mime: 'video/mp4' }
  const assets = { 1: image, 2: audio, 3: video }

  const mountKind = (type, id = null, perms = {}) =>
    mountFile({ config: { type }, assets, modelValue: id ? { id, type: 'file' } : null }, perms)

  it('uses the file profile for unknown types', () => {
    mountKind('unknown').then(({ wrapper }) => {
      expect(wrapper.findComponent(FileField).vm.kind).to.equal('file')
    })
  })

  it('shows the create button of images with image:imagine permission', () => {
    mountKind('image', null, { 'image:imagine': true })
    cy.get('button.btn-create').should('exist')
  })

  it('hides the create button of images without image:imagine permission', () => {
    mountKind('image')
    cy.get('button.btn-create').should('not.exist')
  })

  it('renders image previews', () => {
    mountKind('image', '1')
    cy.get('button.file-preview .v-img img').should('have.attr', 'src', '/storage/files/photo-500.jpg')
    cy.contains('image/jpeg').should('exist')
  })

  it('renders audio controls outside button-like containers', () => {
    mountKind('audio', '2')
    cy.get('audio').should('have.attr', 'controls')
    cy.get('audio').should('have.attr', 'src', '/storage/files/recording.mp3')
    cy.get('audio').parents('button').should('not.exist')
  })

  it('renders video controls', () => {
    mountKind('video', '3')
    cy.get('video').should('have.attr', 'controls')
    cy.get('video').should('have.attr', 'src', '/storage/files/clip.mp4')
  })

  it('uses the compact media actions without a dropzone', () => {
    mountKind('media', null, { 'file:view': true, 'image:imagine': true })
    cy.get('button.btn-add').should('exist')
    cy.get('button.btn-create').should('exist')
    cy.get('button.btn-upload').should('exist')
    cy.get('.dropzone').should('not.exist')
  })

  it('renders media images as previews', () => {
    mountKind('media', '1')
    cy.get('button.file-preview .v-img').should('exist')
  })

  it('renders media videos with controls outside buttons', () => {
    mountKind('media', '3')
    cy.get('video').should('have.attr', 'controls')
    cy.get('video').parents('button').should('not.exist')
  })
})
