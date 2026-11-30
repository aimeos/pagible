import { imageAi } from '../../../js/imageai'

function editor(props = {}) {
  const vm = {
    cropper: {},
    clear: cy.stub(),
    item: { mime: 'image/jpeg' },
    messages: { denied: cy.stub(), error: cy.stub() },
    mutate: cy.stub(),
    readonly: false,
    user: { can: () => true },
    $gettext: (msg) => msg,
    ...props
  }

  for (const name of ['croppedFile', 'erase', 'imageFile', 'inpaint', 'isolate', 'repaint', 'run', 'uncrop', 'upscale']) {
    vm[name] = imageAi.methods[name].bind(vm)
  }

  return vm
}

describe('imageAi', () => {
  it('reports failures while preparing the image to erase', () => {
    const vm = editor({ masked: cy.stub().rejects(new Error('404')) })

    vm.erase()

    cy.wrap(vm.messages.error).should('have.been.calledWith', 'Error erasing image part').then(() => {
      expect(vm.mutate).not.to.have.been.called
    })
  })

  it('reports failures while preparing the image to inpaint', () => {
    const vm = editor({ masked: cy.stub().rejects(new Error('404')) })

    vm.inpaint('a cat')

    cy.wrap(vm.messages.error).should('have.been.calledWith', 'Error editing image part')
  })

  it('reports failures while preparing the image to repaint', () => {
    const vm = editor({ image: cy.stub().rejects(new Error('404')) })

    vm.repaint('a cat')

    cy.wrap(vm.messages.error).should('have.been.calledWith', 'Error editing image')
  })

  it('uploads edited images with their own type instead of the original one', () => {
    const vm = editor({ image: cy.stub().resolves(new Blob(['png'], { type: 'image/png' })) })

    vm.repaint('a cat')

    cy.wrap(vm.mutate).should('have.been.called').then(() => {
      expect(vm.mutate.firstCall.args[2].file.type).to.equal('image/png')
      expect(vm.imageFile(new Blob(['raw'])).type).to.equal('image/jpeg')
    })
  })

  it('starts no other operation while one is running', () => {
    const vm = editor({ aiBusy: true, masked: cy.stub().resolves({}) })

    vm.erase()
    vm.isolate()

    expect(vm.masked).not.to.have.been.called
    expect(vm.mutate).not.to.have.been.called
  })

  it('counts preparing the image as running operation', () => {
    let resolve
    const vm = editor({ masked: cy.stub().returns(new Promise((r) => { resolve = r })), preparing: false })
    vm.mutate = cy.stub().callsFake(() => {
      expect(vm.preparing).to.be.false
      return Promise.resolve()
    })

    const promise = vm.erase()

    expect(vm.preparing).to.be.true
    expect(imageAi.computed.aiBusy.call({ preparing: true, loading: {} })).to.be.true
    resolve({ file: 'file', mask: 'mask' })

    return promise.then(() => {
      expect(vm.mutate).to.have.been.calledOnceWith('image:erase')
      expect(vm.preparing).to.be.false
    })
  })

  it('resets the preparing state if preparing the image fails', () => {
    const vm = editor({ image: cy.stub().rejects(new Error('404')), preparing: false })

    return vm.repaint('a cat').then(() => {
      expect(vm.preparing).to.be.false
      expect(vm.mutate).not.to.have.been.called
      expect(vm.messages.error).to.have.been.calledWith('Error editing image')
    })
  })

  it('returns the promise of every operation', () => {
    const vm = editor({ masked: cy.stub().resolves({}), image: cy.stub().resolves(new Blob(['png'])) })
    vm.mutate = cy.stub().resolves()

    return vm.erase().then(() => {
      expect(vm.inpaint('a cat')?.then).to.be.a('function')
    }).then(() => vm.repaint('a cat'))
  })

  it('reports images that can not be encoded instead of uploading them', () => {
    const canvas = { toBlob: (callback) => callback(null) }
    const vm = editor({ cropper: { getCroppedCanvas: () => canvas } })

    return vm.upscale(2).then(() => {
      expect(vm.mutate).not.to.have.been.called
      expect(vm.messages.error).to.have.been.calledWith('Error upscaling image')
    })
  })

  it('uploads the cropped area as PNG file for isolating, uncropping and upscaling', () => {
    const canvas = { toBlob: (callback) => callback(new Blob(['png'], { type: 'image/png' })) }
    const vm = editor({ cropper: { getCroppedCanvas: () => canvas } })
    vm.mutate = cy.stub().resolves()

    return vm.isolate()
      .then(() => vm.uncrop({ top: 10 }))
      .then(() => vm.upscale(2))
      .then(() => {
        expect(vm.mutate).to.have.been.calledThrice

        for (const call of vm.mutate.getCalls()) {
          expect(call.args[2].file.name).to.equal('image.png')
          expect(call.args[2].file.type).to.equal('image/png')
        }

        expect(vm.mutate.secondCall.args[2]).to.include({ top: 10, right: 0, bottom: 0, left: 0 })
        expect(vm.mutate.thirdCall.args[2].factor).to.equal(2)
      })
  })

  it('resets the preparing state if preparing the image throws', () => {
    const vm = editor({ preparing: false })

    return vm.run('image:repaint', {}, 'Error editing image', () => { throw new Error('sync') }).then(() => {
      expect(vm.preparing).to.be.false
      expect(vm.mutate).not.to.have.been.called
      expect(vm.messages.error).to.have.been.calledWith('Error editing image')
    })
  })

  it('drops the result if another version was restored meanwhile', () => {
    let resolve
    const vm = editor({
      aiBusy: false,
      loading: {},
      readonly: false,
      replace: cy.stub(),
      item: { mime: 'image/png', path: 'files/a.png' },
      user: { can: () => true },
      $apollo: { mutate: () => new Promise((r) => { resolve = r }) }
    })
    vm.mutate = imageAi.methods.mutate.bind(vm)

    const running = vm.mutate('image:upscale', {}, {}, 'Error upscaling image')
    vm.item.path = 'files/b.png'
    resolve({ data: { upscale: 'aW1n' } })

    return running.then(() => {
      expect(vm.replace).not.to.have.been.called
      expect(vm.loading['image:upscale']).to.be.false
    })
  })

  it('neither shows the result nor reports errors after the editor was closed', () => {
    let resolve, reject
    const vm = editor({
      aiBusy: false,
      loading: {},
      readonly: false,
      replace: cy.stub(),
      item: { mime: 'image/png', path: 'files/a.png' },
      user: { can: () => true },
      $apollo: { mutate: cy.stub().callsFake(() => new Promise((res, rej) => { resolve = res; reject = rej })) }
    })
    vm.mutate = imageAi.methods.mutate.bind(vm)

    const done = vm.mutate('image:upscale', {}, {}, 'Error upscaling image')
    vm.destroyed = true
    resolve({ data: { upscale: 'aW1n' } })

    return done.then(() => {
      vm.destroyed = false
      const failed = vm.mutate('image:upscale', {}, {}, 'Error upscaling image')
      vm.destroyed = true
      reject(new Error('500'))
      return failed
    }).then(() => {
      expect(vm.replace).not.to.have.been.called
      expect(vm.clear).not.to.have.been.called
      expect(vm.messages.error).not.to.have.been.called
      expect(vm.loading['image:upscale']).to.be.false
    })
  })

  it('checks the permission before preparing the image', () => {
    const vm = editor({ masked: cy.stub().resolves({}), user: { can: () => false } })

    expect(vm.erase()).to.be.undefined
    expect(vm.messages.denied).to.have.been.calledOnce
    expect(vm.clear).to.have.been.calledOnce
    expect(vm.masked).not.to.have.been.called
    expect(vm.mutate).not.to.have.been.called
  })

  it('sends no request if the editor was closed while preparing the image', () => {
    const vm = editor({ destroyed: true, loading: {}, $apollo: { mutate: cy.stub() } })
    vm.mutate = imageAi.methods.mutate.bind(vm)

    return vm.mutate('image:upscale', {}, {}, 'Error upscaling image').then(() => {
      expect(vm.$apollo.mutate).not.to.have.been.called
      expect(vm.loading['image:upscale']).to.be.undefined
    })
  })
})
