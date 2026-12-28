import { nextTick } from 'vue'
import FileDescriptions from '../../../js/components/FileDescriptions.vue'
import FileDetailItem from '../../../js/components/FileDetailItem.vue'
import FileTranscriptions from '../../../js/components/FileTranscriptions.vue'
import LocalizedText from '../../../js/components/LocalizedText.vue'
import StringField from '../../../js/fields/String.vue'
import { useAppStore, useMessageStore, useSchemaStore, useUserStore } from '../../../js/stores'
import { apolloClient } from '../../../js/graphql'

const stubs = {
  FileDetailItemImage: { template: '<div class="image-stub" />' },
  FileDetailItemVideo: { template: '<div class="video-stub" />' },
  // the app registers all schema fields globally
  String: StringField,
}

const item = {
  disk: 'public',
  id: '1',
  name: 'photo.jpg',
  path: '/files/photo.jpg',
  mime: 'image/jpeg',
  lang: 'en',
  editor: 'admin',
  description: {},
  transcription: {},
  previews: {},
  updated_at: '2024-01-01T00:00:00Z',
}

function mountDetail(props = {}, perms = {}, apollo = {}) {
  return cy.mount(FileDetailItem, {
    props: {
      ...props,
      item: { ...item, ...props.item },
    },
    global: {
      stubs,
      mocks: {
        $apollo: {
          query: () => Promise.resolve({ data: {} }),
          mutate: () => Promise.resolve({ data: {} }),
          cache: { evict() {}, gc() {} },
          ...apollo,
        },
      },
      provide: {
        translate: () => Promise.resolve(['']),
      },
    },
  }).then((mounted) => {
    const user = useUserStore()
    user.me = { permission: perms }

    // the readonly props of the child components are updated with the next render
    return nextTick().then(() => mounted)
  })
}

// replaces the schemas being fetched
function registerMeta(file) {
  Object.assign(useSchemaStore(), { file, loading: true })
}

describe('FileDetailItem', () => {
  it('renders the component', () => {
    mountDetail()
    cy.get('.v-container').should('exist')
  })

  it('edits the meta data registered by extensions and keeps the other entries', () => {
    const meta = { focus: [30, 60], 'photos::camera': 'Canon' }

    mountDetail({ item: { meta } }, { 'file:save': true }).then(() => {
      registerMeta({ 'photos::camera': { type: 'string', max: 10, label: 'Camera' } })
    })

    cy.contains('.item .label', 'Camera').parent().find('textarea:not(.v-textarea__sizer)').should('have.value', 'Canon').type('X').then(() => {
      const emitted = Cypress.vueWrapper.findComponent(FileDetailItem).emitted('patch')
      expect(emitted.at(-1)[0]).to.deep.equal({ meta: { focus: [30, 60], 'photos::camera': 'CanonX' } })
    })
  })

  it('adds registered meta data to files without meta data', () => {
    mountDetail({ item: { meta: null } }, { 'file:save': true }).then(() => {
      registerMeta({ 'photos::camera': { type: 'string', label: 'Camera' } })
    })

    cy.contains('.item .label', 'Camera').parent().find('textarea:not(.v-textarea__sizer)').type('X').then(() => {
      const emitted = Cypress.vueWrapper.findComponent(FileDetailItem).emitted('patch')
      expect(emitted.at(-1)[0]).to.deep.equal({ meta: { 'photos::camera': 'X' } })
    })
  })

  it('reports registered meta data exceeding its limits', () => {
    mountDetail({ item: { meta: { 'photos::camera': 'Canon' } } }, { 'file:save': true }).then(() => {
      registerMeta({ 'photos::camera': { type: 'string', max: 3, label: 'Camera' } })
    })

    cy.get('.item.error').should('contain', 'Camera').then(() => {
      expect(Cypress.vueWrapper.findComponent(FileDetailItem).emitted('error').at(-1)).to.deep.equal([true])
    })
  })

  it('resets the error state when it is shown again', () => {
    mountDetail({}, { 'file:save': true }).then(() => {
      expect(Cypress.vueWrapper.findComponent(FileDetailItem).emitted('error')).to.deep.equal([[false]])
    })
  })

  it('does not report errors of read-only meta data', () => {
    mountDetail({ item: { meta: { 'photos::camera': 'Canon' } } }).then(() => {
      registerMeta({ 'photos::camera': { type: 'string', max: 3, label: 'Camera' } })
    })

    cy.get('.item.error').should('contain', 'Camera').then(() => {
      expect(Cypress.vueWrapper.findComponent(FileDetailItem).emitted('error').flat()).to.not.include(true)
    })
  })

  it('shows the registered meta data read-only without file:save permission', () => {
    mountDetail({ item: { meta: { 'photos::camera': 'Canon' } } }).then(() => {
      registerMeta({ 'photos::camera': { type: 'string', label: 'Camera' } })
    })
    cy.contains('.item .label', 'Camera').parent().find('textarea:not(.v-textarea__sizer)').should('have.attr', 'readonly')
  })

  it('uses the surface color for the URL and copy button area', () => {
    mountDetail()
    cy.get('.file-url-col')
      .then(($col) => {
        $col[0].style.setProperty('--v-theme-background', '30, 41, 59')
        $col[0].style.setProperty('--v-theme-surface', '255, 255, 255')
      })
      .should('have.css', 'background-color', 'rgb(255, 255, 255)')
      .find('.v-btn')
      .should('exist')
  })

  it('renders the name text field with item name', () => {
    mountDetail()
    cy.get('input').first().should('have.value', 'photo.jpg')
  })

  it('places the protection switch before the name field', () => {
    mountDetail({}, { 'file:relocate': true })
    cy.get('.field-protect + .v-row input').first().should('have.value', 'photo.jpg')
    cy.get('.field-protect').should('contain', 'Protect access')
  })

  it('hides the protection switch without file:relocate permission', () => {
    mountDetail()
    cy.get('.field-protect').should('not.exist')
  })

  it('shows the protection switch with file:relocate permission', () => {
    mountDetail({ item: { disk: 'private' } }, { 'file:relocate': true })
    cy.get('.field-protect input[type="checkbox"]').should('be.checked')

    mountDetail({ item: { disk: 'private' } }, { 'file:publish': true, 'file:save': true })
    cy.get('.field-protect').should('not.exist')
  })

  it('denies protecting without file:relocate even with file:save', () => {
    const mutate = cy.stub(apolloClient, 'mutate')

    mountDetail({}, { 'file:save': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)
      const denied = cy.stub(wrapper.vm.messages, 'denied')

      return wrapper.vm.setProtect(true).then(() => {
        expect(denied).to.have.been.calledOnce
        expect(mutate).not.to.have.been.called
      })
    })
  })

  it('moves the file and its previews between public and private disks', () => {
    const mutate = cy.stub(apolloClient, 'mutate').callsFake(({ variables }) => {
      return Promise.resolve({
        data: {
          relocateFile: [{
            disk: variables.disk,
            id: '1',
            editor: 'admin',
            updated_at: '2026-08-03T12:00:00Z',
          }],
        },
      })
    })
    const previews = { 500: 'files/photo-500.jpg' }

    mountDetail(
      { item: { previews } },
      { 'file:relocate': true },
    ).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      return wrapper.vm.setProtect(true).then((result) => {
        expect(result).to.equal(true)
        expect(mutate).to.have.been.calledOnce
        expect(mutate.firstCall.args[0].variables).to.deep.equal({ id: ['1'], disk: 'private' })
        expect(wrapper.emitted('sync')[0][0]).to.include({ disk: 'private' })
        expect(wrapper.emitted('sync')[0][0]).not.to.have.property('previews')
        expect(wrapper.emitted('patch')).to.be.undefined
        expect(wrapper.props('item').disk).to.equal('public')
        expect(wrapper.vm.loading.protect).to.equal(false)

        // the test acts as owner and applies the synced changes
        Object.assign(wrapper.props('item'), wrapper.emitted('sync')[0][0])

        return wrapper.vm.setProtect(false)
      }).then((result) => {
        expect(result).to.equal(true)
        expect(mutate).to.have.been.calledTwice
        expect(mutate.secondCall.args[0].variables).to.deep.equal({ id: ['1'], disk: 'public' })
        expect(wrapper.emitted('sync')[1][0]).to.include({ disk: 'public' })
        expect(wrapper.props('item').previews).to.equal(previews)
      })
    })
  })

  it('renders language select', () => {
    mountDetail()
    cy.get('.v-select').should('exist')
  })

  it('renders image sub-component for image mime types', () => {
    mountDetail()
    cy.get('.image-stub').should('exist')
  })

  it('renders video sub-component for video mime types', () => {
    mountDetail({ item: { mime: 'video/mp4' } })
    cy.get('.video-stub').should('exist')
  })

  it('renders an audio player for audio mime types', () => {
    mountDetail({ item: { mime: 'audio/mpeg', path: 'files/track.mp3' } }).then(() => {
      useAppStore().urlfile = '/storage'
    })
    cy.get('audio.element').should('have.attr', 'src', '/storage/files/track.mp3')
    cy.get('audio.element').should('have.attr', 'controls')
    cy.get('audio.element').should('have.attr', 'crossorigin', 'anonymous')
  })

  it('uses the protected asset route for private audio', () => {
    cy.intercept('GET', '/cmsadminasset/1', {
      statusCode: 200,
      headers: { 'content-type': 'audio/mpeg' },
      body: '',
    })
    mountDetail({ item: { mime: 'audio/mpeg', disk: 'private' } }).then(() => {
      useAppStore().urlasset = '/cmsadminasset/_file_/_variant_'
    })
    cy.get('audio.element').should('have.attr', 'src', '/cmsadminasset/1')
  })

  it('renders fallback SVG for unknown mime types', () => {
    mountDetail({ item: { mime: 'application/pdf' } })
    cy.get('svg').should('exist')
    cy.get('.image-stub').should('not.exist')
    cy.get('.video-stub').should('not.exist')
    cy.get('audio').should('not.exist')
  })

  it('makes name field readonly without file:save permission', () => {
    mountDetail()
    cy.get('input').first().should('have.attr', 'readonly')
  })

  it('makes name field editable with file:save permission', () => {
    mountDetail({}, { 'file:save': true })
    cy.get('input').first().should('not.have.attr', 'readonly')
  })

  it('offers clearing the description and transcription only with file:save permission', () => {
    const texts = { item: { mime: 'video/mp4', description: { en: 'Text' }, transcription: { en: 'WEBVTT' } } }

    mountDetail(texts)
    cy.get('.description textarea').first().should('have.value', 'Text')
    cy.get('.description .v-field__clearable').should('not.exist')
    cy.get('.transcription .v-field__clearable').should('not.exist')

    mountDetail(texts, { 'file:save': true })
    cy.get('.description .v-field__clearable').should('exist')
    cy.get('.transcription .v-field__clearable').should('exist')
  })

  it('emits description updates for frozen file metadata', () => {
    const description = Object.freeze({ en: 'Original description' })

    mountDetail({ item: { description } }, { 'file:save': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      wrapper.findAllComponents(LocalizedText)[0].vm.change('en', 'Updated description')

      expect(wrapper.emitted('patch')).to.deep.equal([[{ description: { en: 'Updated description' } }]])
      expect(wrapper.props('item').description).to.equal(description)
    })
  })

  it('emits transcription updates without changing the item', () => {
    const transcription = { en: 'old' }

    mountDetail({ item: { mime: 'audio/mpeg', transcription } }, { 'file:save': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      wrapper.findAllComponents(LocalizedText)[1].vm.change('de', 'neu')

      expect(wrapper.emitted('patch')).to.deep.equal([[{ transcription: { en: 'old', de: 'neu' } }]])
      expect(transcription).to.deep.equal({ en: 'old' })
    })
  })

  it('emits the new path and mime when a file version is used', () => {
    mountDetail({}, { 'file:save': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      wrapper.vm.use([{ path: 'files/new.png', mime: 'image/png' }])

      expect(wrapper.emitted('patch')).to.deep.equal([[{ path: 'files/new.png', mime: 'image/png' }]])
      expect(wrapper.props('item').path).to.equal('/files/photo.jpg')
      expect(wrapper.emitted('update:file')).to.deep.equal([[null]])
    })
  })

  it('sets and removes the focal point keeping the other meta data', () => {
    mountDetail({ item: { meta: { focus: [10, 20], other: 1 } } }, { 'file:save': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      wrapper.vm.setFocus([10, 20])
      wrapper.vm.setFocus([30, 60])
      wrapper.vm.setFocus(null)

      expect(wrapper.emitted('patch')).to.deep.equal([[{ meta: { focus: [30, 60], other: 1 } }], [{ meta: { other: 1 } }]])
    })
  })

  it('does not change the meta data without focal point to remove', () => {
    mountDetail({ item: { meta: {} } }, { 'file:save': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      wrapper.vm.setFocus(null)

      expect(wrapper.emitted('patch')).to.equal(undefined)
    })
  })

  it('skips translation when all texts are empty', () => {
    mountDetail({ item: { description: { en: '', de: null } } }, { 'file:save': true, 'text:translate': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)

      return wrapper.findComponent(FileDescriptions).vm.translateMap('description').then((texts) => {
        expect(texts).to.deep.equal({})
        expect(wrapper.vm.loading.translate).not.to.equal(true)
        expect(wrapper.emitted('patch')).to.equal(undefined)
      })
    })
  })

  it('keeps translations whose first part is empty', () => {
    cy.stub(apolloClient, 'mutate').resolves({ data: { translate: ['', 'Tschüss'] } })

    mountDetail({ item: { description: { en: 'Hm\nBye' } } }, { 'file:save': true, 'text:translate': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)
      const desc = wrapper.findComponent(FileDescriptions)
      desc.vm.txLocaleItems = () => [{ code: 'de' }]

      // the readonly prop of the child is updated after the permissions are set
      return wrapper.vm.$nextTick()
        .then(() => desc.vm.translateMap('description', (text) => text.split('\n'), (result) => result.join('\n')))
        .then((texts) => {
          expect(texts).to.deep.equal({ de: '\nTschüss' })
          expect(wrapper.emitted('patch')).to.deep.equal([[{ description: { en: 'Hm\nBye', de: '\nTschüss' } }]])
        })
    })
  })

  it('translates only the cue texts and keeps the WebVTT structure', () => {
    const vtt = 'WEBVTT\n\nNOTE keep this\n\ncue-1\n00:00:01.000 --> 00:00:02.000 align:start\nHello\nworld\n\n00:00:03.000 --> 00:00:04.000\nBye'

    const parts = []

    cy.stub(apolloClient, 'mutate').callsFake(({ variables }) => {
      parts.push(...variables.texts)
      return Promise.resolve({ data: { translate: variables.texts.map((text) => text.toUpperCase()) } })
    })

    mountDetail({ item: { mime: 'video/mp4', transcription: { en: vtt } } }, { 'file:save': true, 'text:translate': true }).then(() => {
      const wrapper = Cypress.vueWrapper.findComponent(FileDetailItem)
      const trans = wrapper.findComponent(FileTranscriptions)
      trans.vm.txLocaleItems = () => [{ code: 'de' }]

      // the readonly prop of the child is updated after the permissions are set
      wrapper.vm.$nextTick(() => trans.vm.translateVTT())

      cy.wrap(null).should(() => {
        expect(parts).to.deep.equal(['Hello\nworld', 'Bye'])
        expect(wrapper.emitted('patch')?.[0]?.[0]).to.deep.equal({
          transcription: {
            en: vtt,
            de: 'WEBVTT\n\nNOTE keep this\n\ncue-1\n00:00:01.000 --> 00:00:02.000 align:start\nHELLO\nWORLD\n\n00:00:03.000 --> 00:00:04.000\nBYE'
          }
        })
      })
    })
  })

  it('shows transcription section for audio files', () => {
    mountDetail({ item: { mime: 'audio/mpeg' } })
    cy.contains('Transcriptions').should('exist')
  })

  it('shows transcription section for video files', () => {
    mountDetail({ item: { mime: 'video/mp4' } })
    cy.contains('Transcriptions').should('exist')
  })

  it('hides transcription section for image files', () => {
    mountDetail()
    cy.contains('Transcriptions').should('not.exist')
  })

  it('generates the description in the language of the shown tab', () => {
    const mutate = cy.stub().resolves({ data: { describe: 'Ein Foto' } })

    mountDetail({}, { 'file:save': true, 'file:describe': true }, { mutate }).then(({ wrapper }) => {
      const detail = wrapper.findComponent(FileDetailItem)
      const desc = detail.findComponent(FileDescriptions)

      desc.vm.tabdesc = 'de'
      desc.vm.describe()

      expect(mutate.firstCall.args[0].variables.lang).to.equal('de')
      cy.wrap(detail).should(() => {
        expect(detail.emitted('patch')?.[0]?.[0]?.description).to.deep.equal({ de: 'Ein Foto' })
      })
    })
  })

  it('keeps the description if the generated one is empty', () => {
    const mutate = cy.stub().resolves({ data: { describe: '' } })

    mountDetail({ item: { description: { en: 'Old' } } }, { 'file:save': true, 'file:describe': true }, { mutate }).then(({ wrapper }) => {
      const detail = wrapper.findComponent(FileDetailItem)
      const desc = detail.findComponent(FileDescriptions)

      desc.vm.describe()

      expect(mutate).to.have.been.calledOnce
      cy.wrap(desc.vm).its('loading.describe').should('equal', false).then(() => {
        expect(detail.emitted('patch')).to.equal(undefined)
      })
    })
  })

  it('denies generating the description without file:describe permission', () => {
    const mutate = cy.stub().resolves({ data: { describe: 'Text' } })

    mountDetail({}, { 'file:save': true }, { mutate }).then(({ wrapper }) => {
      const desc = wrapper.findComponent(FileDescriptions)
      const denied = cy.stub(desc.vm.messages, 'denied')

      desc.vm.describe()

      expect(denied).to.have.been.calledOnce
      expect(mutate).not.to.have.been.called
    })
  })

  it('denies transcribing without audio:transcribe permission', () => {
    mountDetail({ item: { mime: 'audio/mpeg' } }, { 'file:save': true }).then(({ wrapper }) => {
      const trans = wrapper.findComponent(FileTranscriptions)
      const denied = cy.stub(trans.vm.messages, 'denied')

      trans.vm.transcribeFile()

      expect(denied).to.have.been.calledOnce
      expect(trans.vm.loading.transcribe).not.to.equal(true)
    })
  })

  it('reports an error if the clipboard is unavailable', () => {
    mountDetail().then(({ wrapper }) => {
      const messages = useMessageStore()
      messages.queue = []

      cy.stub(navigator, 'clipboard').value(undefined)
      wrapper.find('button[title="Copy URL"]').trigger('click')

      expect(messages.queue.map((m) => m.text)).to.deep.equal(['Error copying to clipboard'])
    })
  })

  it('reports an error if copying to the clipboard fails', () => {
    mountDetail().then(({ wrapper }) => {
      const messages = useMessageStore()
      messages.queue = []

      cy.stub(navigator, 'clipboard').value({ writeText: () => Promise.reject(new Error('denied')) })
      wrapper.find('button[title="Copy URL"]').trigger('click')

      cy.wrap(messages).its('queue.length').should('equal', 1).then(() => {
        expect(messages.queue[0].color).to.equal('error')
        expect(messages.queue[0].text).to.contain('Error copying to clipboard')
      })
    })
  })
})

