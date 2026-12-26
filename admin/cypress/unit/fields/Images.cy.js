import { h, ref } from 'vue'
import { VueDraggable } from 'vue-draggable-plus'
import ImagesField from '../../../js/fields/Images.vue'
import { apolloClient } from '../../../js/graphql'
import { useUserStore } from '../../../js/stores'

const imageAssets = {
  '1': { disk: 'public', id: '1', name: 'a.jpg', path: '/files/a.jpg', mime: 'image/jpeg', previews: { '500': '/files/a-500.jpg' } },
  '2': { disk: 'public', id: '2', name: 'b.jpg', path: '/files/b.jpg', mime: 'image/jpeg', previews: { '500': '/files/b-500.jpg' } },
}

function mountImages(props = {}, perms = {}, apollo = {}, edit = null) {
  const { assets, ...rest } = props

  // the file helpers use the shared Apollo client
  cy.stub(apolloClient, 'query').callsFake(apollo.query ?? (() => Promise.resolve({ data: {} })))
  cy.stub(apolloClient, 'mutate').callsFake(apollo.mutate ?? (() => Promise.resolve({ data: {} })))
  cy.stub(apolloClient.cache, 'evict')
  cy.stub(apolloClient.cache, 'gc')

  return cy.mount(ImagesField, {
    props: { config: {}, ...rest },
    global: {
      provide: { edit: assets ? { assets, addAssets: cy.stub(), ...edit } : edit },
    },
  }).then(() => {
    const user = useUserStore()
    user.me = { permission: { 'file:add': true, ...perms } }
  })
}

describe('Images', () => {
  it('renders the images container', () => {
    mountImages()
    cy.get('.images').should('exist')
  })

  it('shows add buttons area when no images and not readonly', () => {
    mountImages()
    cy.get('.add').should('exist')
  })

  it('previews videos and offers videos of the media library if videos are accepted', () => {
    mountImages({
      config: { accept: 'image/*,video/*' },
      modelValue: [{ id: '1', type: 'file' }, { id: '3', type: 'file' }],
      assets: { ...imageAssets, '3': { disk: 'public', id: '3', name: 'c.mp4', path: '/files/c.mp4', mime: 'video/mp4', previews: {} } },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      expect(vm.profile.filter.mime).to.include('video/mp4')
      expect(vm.profile.mime).to.equal('')
    })
    cy.get('.image-preview video').should('have.length', 1)
    cy.get('.image-preview .video-badge').should('have.length', 1)
  })

  it('offers only images of the media library by default', () => {
    mountImages().then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      expect(vm.profile.filter.mime).not.to.include('video/mp4')
      expect(vm.profile.mime).to.equal('image/')
    })
  })

  it('shows upload button', () => {
    mountImages()
    cy.get('.add button.btn-upload').should('exist')
  })

  it('offers public-by-default page access protection', () => {
    mountImages({}, { 'file:relocate': true }).then(({ wrapper }) => {
      expect(wrapper.findComponent(ImagesField).vm.protect).to.equal(false)
    })
    cy.contains('Protect access').should('exist')
  })

  it('shows a lock when the field contains a protected image', () => {
    mountImages({
      label: 'Gallery',
      modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
      assets: {
        ...imageAssets,
        '2': { ...imageAssets['2'], disk: 'private' },
      },
    })

    cy.get('.field-label > .field-lock + span').should('contain', 'Gallery')
  })

  it('relocates every selected image when protection is enabled', () => {
    const assets = {
      '1': { ...imageAssets['1'] },
      '2': { ...imageAssets['2'] },
    }
    const addAssets = cy.spy()
    const mutate = cy.stub().callsFake(({ variables }) =>
      Promise.resolve({
        data: {
          relocateFile: variables.id.map((id) => ({
            id,
            disk: variables.disk,
            editor: 'admin',
            updated_at: '2024-01-02T00:00:00Z',
          })),
        },
      }),
    )

    mountImages(
      {
        modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
        assets,
      },
      { 'file:relocate': true },
      { mutate },
      { addAssets },
    ).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm

      return vm.setProtect(true).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({
          id: ['1', '2'],
          disk: 'private',
        })
        expect(vm.images.every((item) => item.disk === 'private')).to.equal(true)
        expect(vm.images.map((item) => item.path)).to.deep.equal(['/files/a.jpg', '/files/b.jpg'])
        expect(vm.images[0].previews).to.deep.equal(imageAssets['1'].previews)
        expect(addAssets).to.have.been.calledOnce
        expect(addAssets.firstCall.args[0].map((item) => item.id)).to.deep.equal(['1', '2'])
      })
    })
  })

  it('moves images added during a running protection change afterwards', () => {
    const assets = { '1': { ...imageAssets['1'] } }
    const resolvers = []
    const mutate = cy.stub().callsFake(({ variables }) => new Promise((resolve) => {
      resolvers.push(() => resolve({
        data: { relocateFile: variables.id.map((id) => ({ id, disk: variables.disk })) },
      }))
    }))

    mountImages(
      { modelValue: [{ id: '1', type: 'file' }], assets },
      { 'file:relocate': true },
      { mutate },
    ).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      const first = vm.setProtect(true)

      vm.images.push({ ...imageAssets['2'] })
      vm.setProtect(true)
      expect(mutate).to.have.been.calledOnce

      resolvers[0]()

      cy.wrap(mutate).should('have.been.calledTwice').then(() => {
        expect(mutate.secondCall.args[0].variables).to.deep.equal({ id: ['2'], disk: 'private' })
        resolvers[1]()
      })
      cy.wrap(first).then(() => {
        expect(vm.images.every((item) => item.disk === 'private')).to.equal(true)
      })
    })
  })

  it('keeps the public state for images added while making them public', () => {
    const assets = { '1': { ...imageAssets['1'], disk: 'private' } }
    const resolvers = []
    const mutate = cy.stub().callsFake(({ variables }) => new Promise((resolve) => {
      resolvers.push(() => resolve({
        data: { relocateFile: variables.id.map((id) => ({ id, disk: variables.disk })) },
      }))
    }))

    mountImages(
      { modelValue: [{ id: '1', type: 'file' }], assets },
      { 'file:relocate': true },
      { mutate },
    ).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      const move = vm.setProtect(false)

      // the files are still private until the move finishes
      vm.select({ ...imageAssets['2'], id: '3', disk: 'private' })
      expect(vm.protect).to.equal(false)

      resolvers[0]()

      cy.wrap(move).then(() => {
        expect(vm.protect).to.equal(false)
        expect(mutate).to.have.been.calledOnce
      })
    })
  })

  it('reloads every image after a partly failed protection change', () => {
    const assets = {
      '1': { ...imageAssets['1'] },
      '2': { ...imageAssets['2'] },
    }
    const addAssets = cy.spy()
    const mutate = cy.stub().rejects(new Error('Unable to relocate every file'))
    const query = cy.stub().resolves({
      data: {
        files: {
          data: [
            { id: '1', disk: 'private', editor: 'admin', updated_at: '2024-01-02T00:00:00Z' },
            { id: '2', disk: 'public', editor: 'admin', updated_at: '2024-01-01T00:00:00Z' },
          ],
        },
      },
    })

    mountImages(
      {
        modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
        assets,
      },
      { 'file:relocate': true },
      { mutate, query },
      { addAssets },
    ).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm

      return vm.setProtect(true).then(() => {
        expect(query).to.have.been.calledOnce
        expect(query.firstCall.args[0].variables).to.deep.equal({ id: ['1', '2'], first: 2 })
        expect(vm.images.map((item) => item.disk)).to.deep.equal(['private', 'public'])
        expect(vm.images.map((item) => item.path)).to.deep.equal(['/files/a.jpg', '/files/b.jpg'])
        expect(vm.protect).to.equal(false)
        expect(addAssets).to.have.been.calledOnce
      })
    })

    cy.get('.image .v-img').should('have.length', 2)
  })

  it('shows "Add files from URLs" button', () => {
    mountImages({}, { 'file:view': true })
    cy.get('button.btn-add-url').should('exist')
  })

  it('shows "Add files" select button with file:view permission', () => {
    mountImages({}, { 'file:view': true })
    cy.get('.add button.btn-add').should('exist')
  })

  it('shows "Create file" button with image:imagine permission', () => {
    mountImages({}, { 'image:imagine': true })
    cy.get('button.btn-create').should('exist')
  })

  it('hides "Create file" button without image:imagine permission', () => {
    mountImages()
    cy.get('button.btn-create').should('not.exist')
  })

  it('renders images from modelValue and assets', () => {
    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
    })
    cy.get('.image').should('have.length', 2)
  })

  it('shows the images of a value replaced from outside', () => {
    const value = ref([{ id: '1', type: 'file' }])
    const onUpdate = cy.spy().as('update')
    const Host = {
      render: () => h(ImagesField, { modelValue: value.value, config: {}, 'onUpdate:modelValue': onUpdate })
    }

    cy.mount(Host, { global: { provide: { edit: { assets: imageAssets, addAssets: cy.stub() } } } })
    cy.get('.image').should('have.length', 1)
    cy.then(() => { value.value = [{ id: '2', type: 'file' }, { id: '1', type: 'file' }] })
    cy.get('.image').should('have.length', 2)
    cy.then(() => { value.value = [] })
    cy.get('.image').should('have.length', 0)
    cy.get('@update').should('not.have.been.called')
  })

  it('persists images dragged from another images field', () => {
    const onUpdate = cy.spy().as('update')
    const addAssets = cy.spy().as('addAssets')

    mountImages({
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
      'onUpdate:modelValue': onUpdate,
    }, {}, {}, { addAssets }).then(({ wrapper }) => {
      const field = wrapper.findComponent(ImagesField)

      // vue-draggable-plus updates the list before the add event is emitted
      field.vm.images.push(imageAssets['2'])
      field.findComponent(VueDraggable).vm.$emit('add', { newDraggableIndex: 1 })
    })
    cy.get('@addAssets').should('have.been.calledWith', imageAssets['2'])
    cy.get('@update').should('have.been.calledWith', [{ id: '1', type: 'file' }, { id: '2', type: 'file' }])
  })

  it('persists images dragged to another images field', () => {
    const onUpdate = cy.spy().as('update')

    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
      'onUpdate:modelValue': onUpdate,
    }).then(({ wrapper }) => {
      const field = wrapper.findComponent(ImagesField)

      field.vm.images.splice(0, 1)
      field.findComponent(VueDraggable).vm.$emit('remove', { oldDraggableIndex: 0 })
    })
    cy.get('@update').should('have.been.calledWith', [{ id: '2', type: 'file' }])
  })

  it('renders v-img for each loaded image', () => {
    mountImages({
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
    })
    cy.get('.image .v-img').should('have.length', 1)
  })

  it('opens the image from the preview with file:view permission only', () => {
    mountImages({
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
    }).then(({ wrapper }) => {
      cy.stub(wrapper.findComponent(ImagesField).vm, 'open').as('open')
    })

    cy.get('.image > button.image-preview').should('have.class', 'static').click()
    cy.get('@open').should('not.have.been.called')
    cy.then(() => {
      useUserStore().me = { permission: { 'file:add': true, 'file:view': true } }
    })
    cy.get('.image > button.image-preview').should('not.have.class', 'static').click()
    cy.get('@open').should('have.been.calledOnce')
  })

  it('only moves and removes images whose files have been deleted', () => {
    const onUpdate = cy.spy().as('update')

    mountImages({
      modelValue: [{ id: '9', type: 'file' }, { id: '1', type: 'file' }],
      assets: imageAssets,
      'onUpdate:modelValue': onUpdate
    }, { 'file:view': true }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      cy.stub(vm.viewStack, 'openView').as('openView')

      expect(vm.editable(vm.images[0])).to.equal(false)
      expect(vm.editable(vm.images[1])).to.equal(true)
    })

    cy.get('.image-preview').first().should('have.class', 'static').and('not.be.disabled').click()
    cy.get('.image-preview').last().should('not.have.class', 'static')
    cy.get('.image-preview').first().trigger('keydown', { key: 'ArrowRight', altKey: true })
    cy.get('@update').should('have.been.calledWith', [{ id: '1', type: 'file' }, { id: '9', type: 'file' }])
    cy.get('@openView').should('not.have.been.called')
  })

  it('uses a native button for each editable image preview', () => {
    mountImages({
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
    })

    cy.get('.image').should('not.have.attr', 'role')
    cy.get('.image > button.image-preview').should('have.attr', 'aria-label', 'Edit a.jpg')
    cy.get('.image .btn-overlay').parents('button.image-preview').should('not.exist')
  })

  it('removes a failed upload placeholder and releases its preview', () => {
    cy.stub(URL, 'createObjectURL').returns('blob:upload')
    const revokeObjectURL = cy.stub(URL, 'revokeObjectURL')
    const mutate = cy.stub().rejects(new Error('Upload failed'))

    mountImages({}, { 'file:add': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      const file = new File(['image'], 'image.jpg', { type: 'image/jpeg' })

      return vm.add([file]).then(() => {
        expect(revokeObjectURL).to.have.been.calledOnceWith('blob:upload')
        expect(vm.images).to.deep.equal([])
      })
    })
  })

  it('does not emit uploads finished after unmounting', () => {
    let finish
    const mutate = () => new Promise((resolve) => { finish = resolve })

    cy.stub(URL, 'createObjectURL').returns('blob:upload')
    cy.stub(URL, 'revokeObjectURL')

    mountImages({ modelValue: [{ id: '1', type: 'file' }], assets: imageAssets }, {}, { mutate }).then(({ wrapper }) => {
      const comp = wrapper.findComponent(ImagesField)
      const vm = comp.vm
      const file = new File(['image'], 'image.jpg', { type: 'image/jpeg' })
      const done = vm.add([file])

      wrapper.unmount()
      finish({ data: { addFile: { id: '3', disk: 'public', path: '/files/c.jpg', mime: 'image/jpeg', previews: {} } } })

      return done.then(() => {
        expect(comp.emitted('update:modelValue')).to.equal(undefined)
      })
    })
  })

  it('emits only uploaded images without pending uploads', () => {
    mountImages({ modelValue: [{ id: '1', type: 'file' }], assets: imageAssets }).then(({ wrapper }) => {
      const comp = wrapper.findComponent(ImagesField)

      comp.vm.images.push({ disk: 'public', path: 'blob:pending', uploading: true })
      comp.vm.change()

      expect(comp.emitted('update:modelValue').at(-1)[0]).to.deep.equal([{ id: '1', type: 'file' }])
    })
  })

  it('hides add area in readonly mode', () => {
    mountImages({ readonly: true })
    cy.get('.add').should('not.exist')
  })

  it('hides overlay menus in readonly mode', () => {
    mountImages({
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
      readonly: true,
    })
    cy.get('.btn-overlay').should('not.exist')
  })

  it('emits error:true when below config.min', () => {
    const onError = cy.spy().as('error')
    mountImages({
      config: { min: 2 },
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
      onError,
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:true when empty and config.required is set', () => {
    const onError = cy.spy().as('error')
    mountImages({
      config: { required: true },
      modelValue: [],
      assets: imageAssets,
      onError,
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('emits error:false when meeting config.min', () => {
    const onError = cy.spy().as('error')
    mountImages({
      config: { min: 1 },
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
      onError,
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('emits error:true when exceeding config.max', () => {
    const onError = cy.spy().as('error')
    mountImages({
      config: { max: 1 },
      modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
      onError,
    })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('hides the add tile and ignores uploads at config.max', () => {
    mountImages({
      config: { max: 2 },
      modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm
      expect(vm.add([new File(['x'], 'c.jpg', { type: 'image/jpeg' })])).to.equal(undefined)
      expect(vm.images).to.have.length(2)
    })
    cy.get('.add').should('not.exist')
  })

  it('emits error:false when within config.max', () => {
    const onError = cy.spy().as('error')
    mountImages({
      config: { max: 3 },
      modelValue: [{ id: '1', type: 'file' }],
      assets: imageAssets,
      onError,
    })
    cy.get('@error').should('have.been.calledWith', false)
  })

  it('keeps value IDs whose files are not loaded yet', () => {
    const onUpdate = cy.spy().as('update')

    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '3', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
      'onUpdate:modelValue': onUpdate
    }).then(({ wrapper }) => {
      wrapper.findComponent(ImagesField).vm.remove(0)
    })

    cy.get('.image').should('have.length', 2)
    cy.get('@update').should('have.been.calledWith', [{ id: '3', type: 'file' }, { id: '2', type: 'file' }])
  })

  it('moves images past files which are not loaded', () => {
    const onUpdate = cy.spy().as('update')

    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '3', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
      'onUpdate:modelValue': onUpdate
    })

    cy.get('.image .image-preview').first().focus().trigger('keydown', { key: 'ArrowRight', altKey: true })
    cy.get('@update').should('have.been.calledOnceWith', [
      { id: '3', type: 'file' }, { id: '1', type: 'file' }, { id: '2', type: 'file' }
    ])
  })

  it('shows and removes files the user may not see', () => {
    const onUpdate = cy.spy().as('update')

    mountImages({
      config: { max: 2 },
      modelValue: [{ id: '8', type: 'file' }, { id: '9', type: 'file' }],
      assets: {},
      'onUpdate:modelValue': onUpdate
    }).then(({ wrapper }) => {
      cy.get('.image .image-preview').should('have.length', 2).first()
        .should('have.attr', 'aria-label', 'Edit File').find('.v-icon').should('exist')
      cy.get('.add').should('not.exist')
      cy.then(() => wrapper.findComponent(ImagesField).vm.remove(0))
    })

    cy.get('@update').should('have.been.calledOnceWith', [{ id: '9', type: 'file' }])
    cy.get('.add').should('exist')
  })

  it('does not change the protection of files the user may not see', () => {
    const mutate = cy.stub()

    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '9', type: 'file' }],
      assets: { '1': { ...imageAssets['1'], disk: 'private' } }
    }, { 'file:relocate': true }, { mutate }).then(async ({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm

      await vm.setProtect(true)
      await vm.setProtect(false)
      expect(mutate).not.to.have.been.called
      expect(vm.protect).to.equal(false)
    })
    cy.get('.protect input').should('be.disabled').and('not.be.checked')
  })

  it('only protects the loaded files', () => {
    const mutate = cy.stub().resolves({ data: { relocateFile: [{ id: '1', disk: 'private' }] } })

    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '9', type: 'file' }],
      assets: imageAssets
    }, { 'file:relocate': true, 'file:view': true }, { mutate }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(ImagesField).vm

      cy.wrap(null).then(() => vm.setProtect(true)).then(() => {
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables.id).to.deep.equal(['1'])
        expect(vm.images[1]).to.deep.equal({ id: '9' })
        expect(vm.allPrivate).to.equal(true)
      })
    })
  })

  it('does not register dropped files without data in the assets', () => {
    const addAssets = cy.stub()

    mountImages({ modelValue: [{ id: '9', type: 'file' }], assets: {} }, {}, {}, { addAssets }).then(({ wrapper }) => {
      wrapper.findComponent(ImagesField).vm.dropped({ newIndex: 0 })
      expect(addAssets).not.to.have.been.called
    })
  })

  it('shows files when their assets are loaded later', () => {
    const assets = ref({ '1': imageAssets['1'] })
    const onUpdate = cy.spy().as('update')
    const value = [{ id: '1', type: 'file' }, { id: '2', type: 'file' }]
    const Host = {
      render: () => h(ImagesField, { modelValue: value, config: {}, 'onUpdate:modelValue': onUpdate })
    }

    cy.mount(Host, { global: { provide: { edit: { get assets() { return assets.value }, addAssets: cy.stub() } } } })
    cy.get('.image').should('have.length', 2)
    cy.get('.image .v-img').should('have.length', 1)
    cy.then(() => { assets.value = imageAssets })
    cy.get('.image .v-img').should('have.length', 2)
    cy.get('@update').should('not.have.been.called')
  })

  it('moves images with Alt and the arrow keys', () => {
    const onUpdate = cy.spy().as('update')
    mountImages({
      modelValue: [{ id: '1', type: 'file' }, { id: '2', type: 'file' }],
      assets: imageAssets,
      'onUpdate:modelValue': onUpdate,
    })

    cy.get('.image .image-preview').first().should('have.attr', 'aria-keyshortcuts', 'Alt+ArrowLeft Alt+ArrowRight Alt+ArrowUp Alt+ArrowDown')
      .focus().trigger('keydown', { key: 'ArrowRight', altKey: true })
    cy.get('@update').should('have.been.calledOnceWith', [{ id: '2', type: 'file' }, { id: '1', type: 'file' }])
    cy.get('.image .image-preview').last().should('have.focus')

    // the first image can't move further back
    cy.get('.image .image-preview').first().trigger('keydown', { key: 'ArrowLeft', altKey: true })
    cy.get('.image .image-preview').first().trigger('keydown', { key: 'ArrowRight' })
    cy.get('@update').should('have.been.calledOnce')
  })

  it('moves images by a row of the grid with Alt and the up/down keys', () => {
    const onUpdate = cy.spy().as('update')
    const assets = {}
    const value = []

    for (let i = 1; i <= 12; i++) {
      assets[i] = { ...imageAssets['1'], id: String(i), path: `/files/${i}.jpg` }
      value.push({ id: String(i), type: 'file' })
    }

    mountImages({ modelValue: value, assets, 'onUpdate:modelValue': onUpdate })

    cy.get('.image').then(($images) => {
      const perRow = [...$images].filter((el) => el.offsetTop === $images[0].offsetTop).length
      expect(perRow).to.be.lessThan(12)

      cy.get('.image .image-preview').first().focus().trigger('keydown', { key: 'ArrowDown', altKey: true })
      cy.get('@update').should('have.been.calledOnce').then(() => {
        const ids = onUpdate.firstCall.args[0].map((entry) => entry.id)
        expect(ids.indexOf('1')).to.equal(perRow)
      })
    })
  })
})
