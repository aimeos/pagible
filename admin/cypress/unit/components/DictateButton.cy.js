import DictateButton from '../../../js/components/DictateButton.vue'
import { useUserStore } from '../../../js/stores'

function mountButton(props = {}, perms = { 'audio:transcribe': true }) {
  return cy
    .mount(DictateButton, {
      props,
      global: {
        plugins: [{
          install() {
            useUserStore().me = { permission: perms }
          }
        }]
      }
    })
    .then(({ wrapper }) => wrapper.findComponent(DictateButton))
}

describe('DictateButton', () => {
  it('renders the button with audio:transcribe permission', () => {
    mountButton()
    cy.get('button.btn-dictate').should('have.attr', 'aria-pressed', 'false')
  })

  it('hides the button without audio:transcribe permission', () => {
    mountButton({}, {})
    cy.get('button.btn-dictate').should('not.exist')
  })

  it('denies recording without audio:transcribe permission', () => {
    mountButton({}, {}).then((wrapper) => {
      const denied = cy.stub(wrapper.vm.messages, 'denied')

      wrapper.vm.toggle()

      expect(denied).to.have.been.calledOnce
      expect(wrapper.vm.audio).to.be.null
    })
  })

  it('reports and ends the recording state when the recording cannot be started', () => {
    cy.stub(navigator.mediaDevices, 'getUserMedia').rejects(new Error('denied'))
    cy.stub(console, 'error')

    mountButton().then((wrapper) => {
      const error = cy.stub(wrapper.vm.messages, 'error')

      wrapper.vm.toggle()
      expect(wrapper.vm.audio).not.to.be.null

      cy.wrap(wrapper.vm).its('audio').should('be.null')
      cy.then(() => {
        expect(error).to.have.been.calledWithMatch('Error recording audio')
        expect(wrapper.emitted('text')).to.be.undefined
      })
    })
  })

  it('skips the transcription when nothing was recorded', () => {
    mountButton().then((wrapper) => {
      wrapper.vm.audio = Promise.resolve({ stop: () => Promise.resolve(null) })
      wrapper.vm.toggle()

      expect(wrapper.vm.busy).to.equal(true)
      expect(wrapper.vm.audio).to.be.null

      cy.wrap(wrapper.vm).its('busy').should('equal', false)
      cy.then(() => expect(wrapper.emitted('text')).to.be.undefined)
    })
  })

  it('reports a recording that fails to stop', () => {
    mountButton().then((wrapper) => {
      const error = cy.stub(wrapper.vm.messages, 'error')

      wrapper.vm.audio = Promise.resolve({ stop: () => Promise.reject(new Error('encoding failed')) })
      wrapper.vm.toggle()

      cy.wrap(wrapper.vm).its('busy').should('equal', false)
      cy.then(() => {
        expect(error).to.have.been.calledWithMatch('Error recording audio')
        expect(wrapper.emitted('text')).to.be.undefined
      })
    })
  })

  it('emits the dictated text appended to the passed value', () => {
    mountButton({ value: 'Hello' }).then((wrapper) => {
      wrapper.vm.record('world')
      expect(wrapper.emitted('text')).to.deep.equal([['Hello world']])
    })
  })

  it('emits only the dictated text without or with an empty value', () => {
    mountButton().then((wrapper) => {
      wrapper.vm.record('world')
      expect(wrapper.emitted('text')).to.deep.equal([['world']])
    })
    mountButton({ value: '' }).then((wrapper) => {
      wrapper.vm.record('world')
      expect(wrapper.emitted('text')).to.deep.equal([['world']])
    })
  })

  it('discards a transcription finishing after the recording was stopped', () => {
    mountButton().then((wrapper) => {
      let resolve
      const denied = cy.stub(wrapper.vm.messages, 'denied')

      wrapper.vm.audio = Promise.resolve({ stop: () => new Promise((res) => (resolve = res)) })
      wrapper.vm.toggle()

      expect(wrapper.vm.busy).to.equal(true)
      // the recording is stopped asynchronously, Cypress commands may run before
      cy.wrap(null).should(() => expect(resolve).to.be.a('function'))
      cy.then(() => {
        wrapper.vm.stop()
        // without the permission, transcribe() resolves to an empty transcription without a request
        useUserStore().me = { permission: {} }
        resolve(new Blob(['audio']))
      })

      cy.wrap(wrapper.vm).its('busy').should('equal', false)
      cy.then(() => {
        expect(denied).to.have.been.calledOnce
        expect(wrapper.emitted('text')).to.be.undefined
      })
    })
  })

  it('stops the recording when it becomes inactive', () => {
    const stop = cy.stub()

    mountButton().then((wrapper) => {
      wrapper.vm.audio = Promise.resolve({ stop })
      // the props of the wrapped component can't be changed, so the watcher is called directly
      wrapper.vm.$options.watch.active.call(wrapper.vm, false)

      cy.wrap(wrapper.vm).its('audio').should('be.null')
      cy.wrap(stop).should('have.been.calledOnce')
    })
  })
})
