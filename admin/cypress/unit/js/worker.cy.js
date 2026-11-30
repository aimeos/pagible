// runs the real worker, so the encoding is tested in the same environment as in the admin
function encode(channels, length, sampleRate) {
  const worker = new Worker(new URL('../../../js/worker.js', import.meta.url), { type: 'module' })

  return new Promise((resolve, reject) => {
    worker.onmessage = (e) => {
      worker.terminate()
      e.data?.error ? reject(new Error(e.data.error)) : resolve(e.data.mp3)
    }
    worker.onerror = (e) => {
      worker.terminate()
      reject(new Error(e.message || 'worker failed'))
    }
    worker.postMessage({ channels, length, sampleRate }, channels.map((c) => c.buffer))
  })
}

function tone(count, length) {
  return Array.from({ length: count }, (_, c) =>
    Float32Array.from({ length }, (_, i) => Math.sin(i / (5 + c)) * 0.5)
  )
}

// returns the first bytes of the MP3, which must start with an ID3 tag or a frame sync
function header(blob) {
  expect(blob).to.be.instanceOf(Blob)
  expect(blob.type).to.equal('audio/mpeg')
  expect(blob.size).to.be.greaterThan(0)

  return blob.arrayBuffer().then((buffer) => {
    const bytes = new Uint8Array(buffer, 0, 4)
    const id3 = String.fromCharCode(bytes[0], bytes[1], bytes[2]) === 'ID3'

    expect(id3 || (bytes[0] === 0xff && (bytes[1] & 0xe0) === 0xe0)).to.equal(true)
    return bytes
  })
}

describe('worker.js', () => {
  it('encodes mono 16 kHz input with an odd length into a valid MP3', () => {
    const length = 16000 * 2 + 77

    cy.wrap(encode(tone(1, length), length, 16000).then(header)).then((bytes) => {
      // MPEG-2 (version bits 10) with sample rate index 2 = 16000 Hz
      expect((bytes[1] >> 3) & 3).to.equal(2)
      expect((bytes[2] >> 2) & 3).to.equal(2)
    })
  })

  it('mixes stereo input block-wise into a valid MP3', () => {
    const length = 1152 * 3 + 1

    cy.wrap(encode(tone(2, length), length, 16000).then(header))
  })

  it('encodes input shorter than one block', () => {
    cy.wrap(encode(tone(2, 100), 100, 16000).then(header))
  })

  it('encodes recordings at the device sample rate', () => {
    const length = 48000 + 5

    cy.wrap(encode(tone(1, length), length, 48000).then(header))
    cy.wrap(encode(tone(1, length), length, 44100).then(header))
  })
})
