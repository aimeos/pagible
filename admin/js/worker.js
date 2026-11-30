/**
 * @license MIT, https://opensource.org/license/mit
 */

import * as lame from '@breezystack/lamejs'

// lamejs encodes blocks of 1152 samples per MPEG frame
const BLOCK_SIZE = 1152

// valid for all sample rates (MPEG-1, 2 and 2.5) and enough for speech (16 kHz mono)
const BITRATE = 32

/**
 * Encodes PCM data (mono or more channels) to a mono MP3 using lamejs.
 *
 * Channels are mixed and converted to 16-bit samples block-wise, so no full copy of the audio is needed.
 *
 * @param {Array} channels - Audio channels (Float32Arrays, -1 to 1)
 * @param {number} length - Length of the audio data
 * @param {number} sampleRate - Audio sample rate
 * @returns {Blob} - MP3 blob
 */
function encode(channels, length, sampleRate) {
  const encoder = new lame.Mp3Encoder(1, sampleRate, BITRATE)
  const block = new Int16Array(BLOCK_SIZE)
  const count = channels.length
  const mp3 = []

  for (let i = 0; i < length; i += BLOCK_SIZE) {
    const size = Math.min(BLOCK_SIZE, length - i)

    for (let j = 0; j < size; j++) {
      let sum = 0

      for (let c = 0; c < count; c++) {
        sum += channels[c][i + j]
      }

      const s = Math.max(-1, Math.min(1, sum / count))
      block[j] = s < 0 ? s * 0x8000 : s * 0x7fff
    }

    const buffer = encoder.encodeBuffer(size < BLOCK_SIZE ? block.subarray(0, size) : block)
    if (buffer.length > 0) mp3.push(new Uint8Array(buffer))
  }

  const flush = encoder.flush()
  if (flush.length > 0) mp3.push(new Uint8Array(flush))

  return new Blob(mp3, { type: 'audio/mpeg' })
}

self.onmessage = (e) => {
  // Expect to receive AudioBuffer channel arrays, length and sampleRate
  const { channels, length, sampleRate } = e.data

  // errors are posted back because the caller would wait forever otherwise
  try {
    self.postMessage({ mp3: encode(channels, length, sampleRate) })
  } catch (error) {
    self.postMessage({ error: error?.message || String(error) })
  }
}
