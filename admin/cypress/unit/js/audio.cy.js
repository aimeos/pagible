import { recording, toMp3, transcription } from '../../../js/audio'

describe('transcription()', () => {
  describe('asText()', () => {
    it('returns empty string for empty list', () => {
      expect(transcription().asText()).to.equal('')
    })

    it('joins text segments with newline by default', () => {
      const list = [
        { start: 0, end: 1, text: 'Hello' },
        { start: 1, end: 2, text: 'World' },
      ]
      expect(transcription(list).asText()).to.equal('Hello\nWorld')
    })

    it('uses a custom separator', () => {
      const list = [
        { start: 0, end: 1, text: 'Hello' },
        { start: 1, end: 2, text: 'World' },
      ]
      expect(transcription(list).asText(' ')).to.equal('Hello World')
    })

    it('handles missing text property gracefully', () => {
      const list = [{ start: 0, end: 1 }, { start: 1, end: 2, text: 'OK' }]
      expect(transcription(list).asText()).to.equal('\nOK')
    })
  })

  describe('asVTT()', () => {
    it('returns "WEBVTT\\n\\n" for an empty list', () => {
      expect(transcription().asVTT()).to.equal('WEBVTT\n\n')
    })

    it('formats a single cue correctly', () => {
      const list = [{ start: 0, end: 1.5, text: 'Hello' }]
      const vtt = transcription(list).asVTT()
      expect(vtt).to.contain('WEBVTT')
      expect(vtt).to.contain('1\n00:00:00.000 --> 00:00:01.500\nHello')
    })

    it('removes blank lines and arrows from the cue text', () => {
      const list = [{ start: 0, end: 1, text: 'One\n\n\nTwo --> Three\n' }, { start: 1, end: 2, text: null }]
      const vtt = transcription(list).asVTT()
      expect(vtt).to.equal('WEBVTT\n\n1\n00:00:00.000 --> 00:00:01.000\nOne\nTwo -> Three\n\n2\n00:00:01.000 --> 00:00:02.000\n\n')
    })

    it('formats timestamps for long durations correctly', () => {
      const list = [{ start: 3661.123, end: 7322.456, text: 'Long' }]
      const vtt = transcription(list).asVTT()
      expect(vtt).to.contain('01:01:01.123 --> 02:02:02.456')
    })

    it('handles multiple cues with sequential numbering', () => {
      const list = [
        { start: 0, end: 1, text: 'First' },
        { start: 1, end: 2, text: 'Second' },
        { start: 2, end: 3, text: 'Third' },
      ]
      const vtt = transcription(list).asVTT()
      expect(vtt).to.contain('1\n00:00:00.000 --> 00:00:01.000\nFirst')
      expect(vtt).to.contain('2\n00:00:01.000 --> 00:00:02.000\nSecond')
      expect(vtt).to.contain('3\n00:00:02.000 --> 00:00:03.000\nThird')
    })

    it('defaults start, end, and text when properties are missing', () => {
      const list = [{}]
      const vtt = transcription(list).asVTT()
      expect(vtt).to.contain('1\n00:00:00.000 --> 00:00:00.000\n')
    })

    it('formats sub-second timestamps with 3-digit milliseconds', () => {
      const list = [{ start: 0.5, end: 0.75, text: 'Quick' }]
      const vtt = transcription(list).asVTT()
      expect(vtt).to.contain('00:00:00.500 --> 00:00:00.750')
    })
  })
})

describe('recording()', () => {
  it('releases the audio resources and can be started again after a failed start', () => {
    const getUserMedia = cy.stub(navigator.mediaDevices, 'getUserMedia').rejects(new Error('denied'))
    const revoke = cy.spy(URL, 'revokeObjectURL')
    const rec = recording()

    cy.wrap(rec.start().then(() => 'started', (error) => error.message)).should('equal', 'denied')
    cy.then(() => {
      expect(revoke).to.have.been.calledOnce
      return rec.start().catch(() => null)
    })
    cy.then(() => {
      expect(getUserMedia).to.have.been.calledTwice
    })
  })

  it('returns null when stopping a recording that was not started', () => {
    cy.wrap(recording().stop()).should('equal', null)
  })
})

describe('toMp3()', () => {
  it('rejects empty input instead of fetching the current page', () => {
    const fetch = cy.spy(window, 'fetch')

    cy.wrap(toMp3('').then(() => 'converted', (error) => error.message)).should('contain', 'No audio input')
    cy.then(() => expect(fetch).not.to.have.been.called)
  })

  it('rejects failed audio downloads with the status', () => {
    cy.stub(window, 'fetch').resolves(new Response('missing', { status: 404 }))

    cy.wrap(toMp3('/audio.mp3').then(() => 'converted', (error) => error.message)).should('contain', '404')
  })

  it('rejects and terminates the worker if encoding fails', () => {
    const terminate = cy.stub()

    cy.stub(window, 'Worker').callsFake(function () {
      this.terminate = terminate
      this.postMessage = () => setTimeout(() => this.onmessage({ data: { error: 'encoding failed' } }))
    })

    const buffer = new AudioBuffer({ length: 100, numberOfChannels: 1, sampleRate: 16000 })

    cy.wrap(toMp3(buffer).then(() => 'converted', (error) => error.message)).should('equal', 'encoding failed')
    cy.then(() => expect(terminate).to.have.been.calledOnce)
  })

  it('resolves the encoded MP3 posted by the worker', () => {
    const mp3 = new Blob(['mp3'], { type: 'audio/mpeg' })

    cy.stub(window, 'Worker').callsFake(function () {
      this.terminate = cy.stub()
      this.postMessage = () => setTimeout(() => this.onmessage({ data: { mp3 } }))
    })

    const buffer = new AudioBuffer({ length: 100, numberOfChannels: 1, sampleRate: 16000 })

    cy.wrap(toMp3(buffer)).should('equal', mp3)
  })
  it('decodes media into 16 kHz audio with an offline context', () => {
    const decoded = new AudioBuffer({ length: 160, numberOfChannels: 2, sampleRate: 16000 })
    const decode = cy.stub().resolves(decoded)
    const mp3 = new Blob(['mp3'], { type: 'audio/mpeg' })
    let message

    cy.stub(window, 'OfflineAudioContext').callsFake(function () {
      this.decodeAudioData = decode
    })
    cy.stub(window, 'Worker').callsFake(function () {
      this.terminate = cy.stub()
      this.postMessage = (data) => {
        message = data
        setTimeout(() => this.onmessage({ data: { mp3 } }))
      }
    })

    const data = new ArrayBuffer(8)

    cy.wrap(toMp3(data)).should('equal', mp3)
    cy.then(() => {
      expect(window.OfflineAudioContext).to.have.been.calledWithNew
      expect(window.OfflineAudioContext).to.have.been.calledWith(1, 1, 16000)
      expect(decode).to.have.been.calledOnceWith(data)
      expect(message.sampleRate).to.equal(16000)
      expect(message.length).to.equal(160)
      expect(message.channels).to.have.length(2)
    })
  })

  it('resamples decoded audio to 16 kHz', () => {
    let message

    cy.stub(window, 'Worker').callsFake(function () {
      this.terminate = cy.stub()
      this.postMessage = (data) => {
        message = data
        setTimeout(() => this.onmessage({ data: { mp3: new Blob(['mp3']) } }))
      }
    })

    // 0.5s of 48 kHz stereo silence as 16-bit PCM WAV
    const rate = 48000
    const frames = rate / 2
    const view = new DataView(new ArrayBuffer(44 + frames * 4))
    const text = (offset, str) => [...str].forEach((ch, i) => view.setUint8(offset + i, ch.charCodeAt(0)))

    text(0, 'RIFF')
    view.setUint32(4, 36 + frames * 4, true)
    text(8, 'WAVEfmt ')
    view.setUint32(16, 16, true)
    view.setUint16(20, 1, true)
    view.setUint16(22, 2, true)
    view.setUint32(24, rate, true)
    view.setUint32(28, rate * 4, true)
    view.setUint16(32, 4, true)
    view.setUint16(34, 16, true)
    text(36, 'data')
    view.setUint32(40, frames * 4, true)

    cy.wrap(toMp3(new Blob([view.buffer], { type: 'audio/wav' })))
    cy.then(() => {
      expect(message.sampleRate).to.equal(16000)
      expect(message.length).to.equal(8000)
      expect(message.channels).to.have.length(2)
    })
  })
})
