import { cueText } from './vtt'

// Maximum recording length in seconds, further audio data is dropped
const MAX_SECONDS = 180

// Speech-to-text models work on 16 kHz audio, higher rates only cost memory and upload size
const SAMPLE_RATE = 16000

/**
 * Provides audio recording functionality using the MediaRecorder API.
 *
 * @returns Recording object with start() and stop() methods
 */
export function recording() {
  let audioContext
  let source
  let stream
  let node
  let active = false
  // stop() was called while start() was still initializing
  let cancelled = false
  let chunks = []
  let samples = 0
  let blobUrl

  // releases the audio context, the worklet and the microphone
  async function release() {
    // a restart while closing must not lose its new context and blob URL
    const context = audioContext
    const url = blobUrl

    stream?.getTracks().forEach((t) => t.stop())
    source?.disconnect()
    node?.disconnect()
    audioContext = source = stream = node = blobUrl = null

    if (url) {
      URL.revokeObjectURL(url)
    }

    await context?.close().catch(() => {})
  }

  // sets up the audio worklet and connects the microphone
  async function init() {
    const blob = new Blob(
      [
        `
      class RecorderProcessor extends AudioWorkletProcessor {
        process(inputs) {
          const input = inputs[0]
          if (input && input[0]) this.port.postMessage(input[0])
          return true
        }
      }
      registerProcessor('recorder-processor', RecorderProcessor)
    `
      ],
      { type: 'application/javascript' }
    )

    audioContext = new AudioContext()
    blobUrl = URL.createObjectURL(blob)
    await audioContext.audioWorklet.addModule(blobUrl)

    node = new AudioWorkletNode(audioContext, 'recorder-processor')

    // the worklet posts render quanta of 128 frames, so the limit is counted in samples
    const maxSamples = audioContext.sampleRate * MAX_SECONDS

    node.port.onmessage = (e) => {
      if (samples < maxSamples) {
        chunks.push(new Float32Array(e.data))
        samples += e.data.length
      }
    }

    // kept separately, so the microphone is released even if creating the source fails
    stream = await navigator.mediaDevices.getUserMedia({ audio: true })

    source = audioContext.createMediaStreamSource(stream)
    source.connect(node)
  }

  return {
    async start() {
      if (active) {
        // a start() while the initialization is pending continues that recording
        cancelled = false
        return this
      }
      active = true

      try {
        await init()
      } catch (error) {
        active = cancelled = false
        chunks = []
        samples = 0
        await release()
        throw error
      }

      // stopped while waiting for the microphone permission
      if (cancelled) {
        active = cancelled = false
        chunks = []
        samples = 0
        await release()
      }

      return this
    },

    /**
     * Stops the recording
     *
     * @returns {Promise<AudioBuffer|null>} Recorded audio or null if nothing was recorded
     */
    async stop() {
      if (active && (!node || !source)) {
        // start() releases everything once the initialization is finished
        cancelled = true
        return null
      }
      if (!active) return null
      active = false

      const sampleRate = audioContext.sampleRate
      await release()

      const buffer = new Float32Array(samples)
      let offset = 0

      for (const chunk of chunks) {
        buffer.set(chunk, offset)
        offset += chunk.length
      }

      chunks = []
      samples = 0

      if (!buffer.length) return null

      const audioBuffer = new AudioBuffer({ length: buffer.length, numberOfChannels: 1, sampleRate })
      audioBuffer.getChannelData(0).set(buffer)

      return audioBuffer
    }
  }
}

/**
 * Converts the audio data to a MP3 file (mono).
 *
 * @param {*} input - URL, Blob, ArrayBuffer, or AudioBuffer
 * @returns {Promise} - Promise with MP3 blob
 */
export async function toMp3(input) {
  const channels = []
  let audioBuffer

  if (!input) {
    throw new Error('toMp3(): No audio input')
  }

  if (input instanceof AudioBuffer) {
    // recordings are short (MAX_SECONDS), so they are encoded at their own sample rate
    audioBuffer = input
  } else {
    let data

    if (input instanceof ArrayBuffer) {
      data = input
    } else if (typeof input === 'string' || input instanceof URL) {
      const response = await fetch(input)

      if (!response.ok) {
        throw new Error(`toMp3(): Fetching audio failed with status ${response.status}`)
      }

      data = await response.arrayBuffer()
    } else if (input instanceof Blob) {
      data = await input.arrayBuffer()
    } else {
      throw new Error(
        'toMp3(): Unsupported input type. Expected URL, Blob, ArrayBuffer, or AudioBuffer.'
      )
    }

    // decodeAudioData() resamples to the context rate, the offline context itself never renders
    audioBuffer = await new OfflineAudioContext(1, 1, SAMPLE_RATE).decodeAudioData(data)
    data = null // decoding detaches the buffer in most browsers, don't keep it otherwise
  }

  // channels are mixed to mono block-wise in the worker to avoid another full copy
  for (let i = 0; i < audioBuffer.numberOfChannels; i++) {
    channels.push(audioBuffer.getChannelData(i))
  }

  const worker = new Worker(new URL('./worker.js', import.meta.url), { type: 'module' })

  return new Promise((resolve, reject) => {
    worker.onmessage = (e) => {
      worker.terminate()
      e.data?.error ? reject(new Error(e.data.error)) : resolve(e.data?.mp3)
    }
    worker.onerror = (e) => {
      worker.terminate()
      reject(new Error(e.message || 'Audio conversion failed'))
    }
    worker.postMessage(
      {
        channels, // audioBuffer itself isn't transferable
        length: audioBuffer.length,
        sampleRate: audioBuffer.sampleRate
      },
      channels.map((c) => c.buffer) // Transfer with zero-copy
    )
  })
}

/**
 * Transcribes a list of audio segments into text.
 *
 * @param {*} list List of sements with { start, end, text } structure
 * @returns Transcription object with asText() and asVTT() methods
 */
export function transcription(list = []) {
  return {
    asText(sep = '\n') {
      return list.map((e) => e.text ?? '').join(sep)
    },

    /**
     * Returns the list as a valid WebVTT string
     * Expects list items to have { start, end, text } structure
     */
    asVTT() {
      return (
        'WEBVTT\n\n' +
        list
          .map((item, i) => {
            const { start = 0, end = 0 } = item
            const text = cueText(item.text)

            const formatTime = (s) => {
              const ms = Math.floor((s % 1) * 1000)
              const totalSeconds = Math.floor(s)

              const hours = String(Math.floor(totalSeconds / 3600)).padStart(2, '0')
              const minutes = String(Math.floor((totalSeconds % 3600) / 60)).padStart(2, '0')
              const seconds = String(totalSeconds % 60).padStart(2, '0')

              return `${hours}:${minutes}:${seconds}.${String(ms).padStart(3, '0')}`
            }

            return `${i + 1}\n${formatTime(start)} --> ${formatTime(end)}\n${text}\n`
          })
          .join('\n')
      )
    }
  }
}
