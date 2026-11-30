/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import gettext from './i18n'
import { apolloClient } from './graphql'
import { toMp3, transcription } from './audio'
import { useUserStore, useMessageStore } from './stores'
import { safeParse } from './json'

const TRANSCRIBE = gql`
  mutation ($file: Upload!) {
    transcribe(file: $file)
  }
`

const TRANSLATE = gql`
  mutation ($texts: [String!]!, $to: String!, $from: String, $context: String) {
    translate(texts: $texts, to: $to, from: $from, context: $context)
  }
`

const WRITE_TEXT = gql`
  mutation ($prompt: String!, $context: String, $files: [String!]) {
    write(prompt: $prompt, context: $context, files: $files)
  }
`

/**
 * Transcribes audio/video from a media URL to text via GraphQL
 *
 * Requires `audio:transcribe` permission. Converts the media to MP3 before uploading.
 *
 * @param {string|AudioBuffer} input Resolved media URL (e.g. from fileurl()) or audio buffer
 * @returns {Promise<object>} Transcription object (empty on permission denial or error)
 */
export function transcribe(input) {
  const user = useUserStore()
  const messages = useMessageStore()
  const { $gettext } = gettext

  if (!user.can('audio:transcribe')) {
    messages.denied()
    return Promise.resolve(transcription())
  }

  return toMp3(input)
    .then((blob) => {
      return apolloClient.mutate({
        mutation: TRANSCRIBE,
        variables: {
          file: new File([blob], 'audio.mp3', { type: 'audio/mpeg' })
        },
        context: {
          hasUpload: true
        }
      })
    })
    .then((result) => {
      return transcription(safeParse(result.data?.transcribe || '[]', []))
    })
    .catch((error) => {
      messages.error($gettext('Error transcribing file'), error)
      return transcription()
    })
}

/**
 * Translates one or more texts to a target language via GraphQL
 *
 * Requires `text:translate` permission.
 *
 * @param {string|string[]} texts Text(s) to translate
 * @param {string} to Target language code (e.g. 'DE', 'FR')
 * @param {string|null} from Source language code or null for auto-detection
 * @param {string|null} context Additional context to improve translation quality
 * @returns {Promise<string[]|null>} Translated texts or null if denied, invalid or on error
 */
export function translate(texts, to, from = null, context = null) {
  const user = useUserStore()
  const messages = useMessageStore()
  const { $gettext } = gettext

  if (!user.can('text:translate')) {
    messages.denied()
    return Promise.resolve(null)
  }

  if (!Array.isArray(texts)) {
    texts = [texts].filter((v) => !!v)
  }

  if (!texts.length) {
    return Promise.resolve([])
  }

  if (!to) {
    messages.add($gettext('Target language is required'), 'error')
    return Promise.resolve(null)
  }

  return apolloClient
    .mutate({
      mutation: TRANSLATE,
      variables: {
        texts: texts,
        to: to.toUpperCase(),
        from: from?.toUpperCase(),
        context: context
      }
    })
    .then((result) => {
      return result.data?.translate || []
    })
    .catch((error) => {
      messages.error($gettext('Error translating texts'), error)
      return null
    })
}

/**
 * Generates text from a prompt using AI via GraphQL
 *
 * Requires `text:write` permission.
 *
 * @param {string} prompt Instructions for text generation
 * @param {string|string[]} context Additional context strings joined with newlines
 * @param {string[]} files File URLs to include as context for the AI
 * @returns {Promise<string|null>} Generated text or null if denied, invalid or on error
 */
export function write(prompt, context = [], files = []) {
  const user = useUserStore()
  const messages = useMessageStore()
  const { $gettext } = gettext

  if (!user.can('text:write')) {
    messages.denied()
    return Promise.resolve(null)
  }

  prompt = String(prompt ?? '').trim()

  if (!prompt) {
    messages.add($gettext('Prompt is required for generating text'), 'error')
    return Promise.resolve(null)
  }

  context = [].concat(context, 'Only return the requested data without any additional information')

  return apolloClient
    .mutate({
      mutation: WRITE_TEXT,
      variables: {
        prompt: prompt,
        context: context.filter((v) => !!v).join('\n'),
        files: files.filter((v) => !!v)
      }
    })
    .then((result) => {
      // multi-line answers can be quoted too, empty answers are failures like errors
      return result.data?.write?.replace(/^"([\s\S]*)"$/, '$1') || null
    })
    .catch((error) => {
      messages.error($gettext('Error generating text'), error)
      return null
    })
}
