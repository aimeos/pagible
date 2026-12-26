import { addFile, canvasBlob, createFile, fetchFileDisks, relocateFiles, usedFiles, videoSize } from '../../../js/files'
import { apolloClient } from '../../../js/graphql'
import { useMessageStore, useUserStore } from '../../../js/stores'
import { webm } from '../../support/video'

describe('relocateFiles()', () => {
  const response = { data: { relocateFile: [{ id: '1', disk: 'private' }] } }

  it('invalidates the files lists', () => {
    const evict = cy.stub(apolloClient.cache, 'evict')
    const gc = cy.stub(apolloClient.cache, 'gc')
    const mutate = cy.stub(apolloClient, 'mutate').resolves(response)

    return relocateFiles(['1'], 'public').then((items) => {
      expect(items).to.deep.equal(response.data.relocateFile)
      expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1'], disk: 'public' })
      expect(evict).to.have.been.calledWith({ id: 'ROOT_QUERY', fieldName: 'files' })
      expect(gc).to.have.been.calledOnce
    })
  })
})

describe('addFile()', () => {
  it('resolves to the created file', () => {
    cy.stub(apolloClient, 'mutate').resolves({ data: { addFile: { id: '1', disk: 'public' } } })
    cy.stub(apolloClient.cache, 'evict')
    cy.stub(apolloClient.cache, 'gc')

    return addFile({ disk: 'public', input: { path: 'https://example.com/a.png' } }).then((item) => {
      expect(item.id).to.equal('1')
    })
  })

  it('shows an error and resolves to null if adding failed', () => {
    cy.stub(apolloClient, 'mutate').rejects(new Error('failed'))
    const error = cy.stub(console, 'error')

    return addFile({ disk: 'public', input: { path: 'https://example.com/a.png' } }).then((item) => {
      error.restore()
      expect(item).to.equal(null)
      expect(useMessageStore().queue[0].text).to.contain('https://example.com/a.png')
    })
  })

  it('treats an empty response as failure', () => {
    cy.stub(apolloClient, 'mutate').resolves({ data: { addFile: null } })
    const error = cy.stub(console, 'error')

    return addFile({ disk: 'public', input: { path: 'https://example.com/b.png' } }).then((item) => {
      error.restore()
      expect(item).to.equal(null)
      expect(useMessageStore().queue.some((msg) => msg.text.includes('https://example.com/b.png'))).to.be.true
    })
  })
})

describe('fetchFileDisks()', () => {
  it('fetches all files in batches of 100', () => {
    const ids = Array.from({ length: 250 }, (_, i) => 'file-' + i)
    const query = cy.stub(apolloClient, 'query').callsFake(({ variables }) => Promise.resolve({
      data: { files: { data: variables.id.map((id) => ({ id, disk: 'public' })) } }
    }))

    return fetchFileDisks(ids).then((items) => {
      expect(query).to.have.been.calledThrice
      expect(query.getCalls().map((call) => call.args[0].variables.first)).to.deep.equal([100, 100, 50])
      expect(query.firstCall.args[0].fetchPolicy).to.equal('no-cache')
      expect(items.map((item) => item.id)).to.deep.equal(ids)
    })
  })

  it('fetches nothing without IDs', () => {
    const query = cy.stub(apolloClient, 'query')

    return fetchFileDisks([]).then((items) => {
      expect(query).not.to.have.been.called
      expect(items).to.deep.equal([])
    })
  })
})

describe('canvasBlob()', () => {
  it('resolves to the encoded image', () => {
    const blob = new Blob(['png'], { type: 'image/png' })
    const toBlob = cy.stub().callsFake((callback) => callback(blob))

    return canvasBlob({ toBlob }, 'image/png', 1).then((result) => {
      expect(result).to.equal(blob)
      expect(toBlob.firstCall.args.slice(1)).to.deep.equal(['image/png', 1])
    })
  })

  it('rejects if the canvas can not be encoded', () => {
    return canvasBlob({ toBlob: (callback) => callback(null) }).then(
      () => { throw new Error('resolved') },
      (error) => expect(error.message).to.equal('Canvas can not be encoded')
    )
  })

  it('rejects if encoding the canvas throws', () => {
    const toBlob = () => { throw new DOMException('tainted', 'SecurityError') }

    return canvasBlob({ toBlob }).then(
      () => { throw new Error('resolved') },
      (error) => expect(error.name).to.equal('SecurityError')
    )
  })
})

describe('videoSize()', () => {
  it('resolves to null if the video is invalid or not loaded in time', () => {
    const file = new File(['invalid'], 'video.webm', { type: 'video/webm' })

    return videoSize(file).then((size) => {
      expect(size).to.equal(null)
      return videoSize(file, 0)
    }).then((size) => {
      expect(size).to.equal(null)
    })
  })
})

describe('createFile()', () => {
  it('adds the size of uploaded videos and video URLs', () => {
    useUserStore().me = { permission: {} }
    const mutate = cy.stub(apolloClient, 'mutate').resolves({ data: { addFile: { id: '1' } } })
    const meta = () => JSON.parse(mutate.lastCall.args[0].variables.input.meta)

    const file = webm()
    const path = URL.createObjectURL(file)

    return createFile({ disk: 'public', file }).then(() => {
      expect(meta()).to.deep.equal({ size: [64, 36] })
      return createFile({ disk: 'public', input: { path, name: 'a', meta: '{"focus":[30,60]}' } }, null, 'video/webm')
    }).then(() => {
      expect(meta()).to.deep.equal({ focus: [30, 60], size: [64, 36] })
      expect(mutate.lastCall.args[0].variables.input).to.include({ path, name: 'a' })
      URL.revokeObjectURL(path)
    })
  })

  it('uploads videos without size if the browser can not read them', () => {
    useUserStore().me = { permission: {} }
    const mutate = cy.stub(apolloClient, 'mutate').resolves({ data: { addFile: { id: '1' } } })

    return createFile({ disk: 'public', file: new File(['x'], 'a.mp4', { type: 'video/mp4' }) }).then(() => {
      expect(mutate.lastCall.args[0].variables.input).to.equal(undefined)
    })
  })

  const create = (input, lang) => {
    const mutate = apolloClient.mutate.restore ? apolloClient.mutate : cy.stub(apolloClient, 'mutate')
    mutate.resolves({ data: { addFile: { id: '1' } } })
    return createFile({ disk: 'public', input }, lang).then(() => mutate.lastCall.args[0].variables)
  }

  it('adds language-neutral files for unrestricted users', () => {
    useUserStore().me = { permission: {} }

    return create({ name: 'a' }, 'de').then((variables) => {
      expect(variables.input).to.deep.equal({ name: 'a' })
    })
  })

  it('adds files in a writable language for restricted users', () => {
    useUserStore().me = { permission: {}, langs: ['de', 'fr'] }

    return create({ name: 'a' }, 'fr').then((variables) => {
      expect(variables.input).to.deep.equal({ name: 'a', lang: 'fr' })
      return create(undefined, 'en')
    }).then((variables) => {
      expect(variables.input).to.deep.equal({ lang: 'de' })
      return create({ lang: 'it' })
    }).then((variables) => {
      expect(variables.input).to.deep.equal({ lang: 'it' })
    })
  })
})

describe('usedFiles()', () => {
  const image = (id) => ({ id, type: 'file' })

  it('returns no IDs for entries without files', () => {
    expect(usedFiles([])).to.deep.equal([])
    expect(usedFiles([{ type: 'text', data: { text: 'f1' } }, { type: 'reference', refid: 'e1' }])).to.deep.equal([])
  })

  it('does not mix up elements of the "file" type with file references', () => {
    expect(usedFiles([{ id: 'c1', type: 'file', data: { file: image('f1') } }])).to.deep.equal(['f1'])
  })

  it('ignores the "refid" of other elements', () => {
    const elements = { e1: { files: [{ id: 'f1' }] } }
    expect(usedFiles([{ type: 'heading', data: {}, refid: 'e1' }], elements)).to.deep.equal([])
  })

  it('returns each file of the entries and their shared elements once', () => {
    const entries = [
      { id: 'c1', type: 'text', data: { a: image('f1'), b: [image('f2')] } },
      { id: 'c2', type: 'text', data: { a: image('f1') } },
      { id: 'c3', type: 'reference', refid: 'e1' },
    ]
    const elements = { e1: { files: [{ id: 'f2' }, { id: 'f3' }] }, e2: { files: [{ id: 'f4' }] } }

    expect(usedFiles(entries, elements)).to.deep.equal(['f1', 'f2', 'f3'])
  })
})
