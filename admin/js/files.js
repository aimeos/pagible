/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { apolloClient, invalidateList, PAGE_LIMIT } from './graphql'
import { useMessageStore, useUserStore } from './stores'
import gettext from './i18n'
import { fileurl } from './urls'
import { parseJson } from './json'
import { chunked } from './utils'
import { LATEST_FIELDS } from './lists'

export const FILE_FIELDS = gql`
  fragment CmsFileFields on File {
    disk
    id
    lang
    mime
    name
    tag
    path
    previews
    description
    transcription
    meta
    editor
    created_at
    updated_at
    deleted_at
    latest {
      data
      aux
    }
  }
`

// fields of the file list rows
export const FILE_LIST_FIELDS = `...CmsFileFields
        latest {
          ${LATEST_FIELDS}
        }
        byversions_count`

const ADD_FILE = gql`
  ${FILE_FIELDS}
  mutation ($input: FileInput, $file: Upload, $disk: FileDisk) {
    addFile(input: $input, file: $file, disk: $disk) {
      ...CmsFileFields
    }
  }
`

/**
 * Reads the size of the video, which can't be measured by the server
 *
 * @param {File|string} source Video file or URL
 * @param {number} timeout Milliseconds to wait for the metadata of the video
 * @returns {Promise<Array|null>} Size as [width, height] or null if the browser can't read the video
 */
export function videoSize(source, timeout = 5000) {
  return new Promise((resolve) => {
    const url = typeof source === 'string' ? source : URL.createObjectURL(source)
    const video = document.createElement('video')
    const done = () => {
      const { videoWidth, videoHeight } = video

      clearTimeout(timer)
      video.onloadedmetadata = video.onerror = null
      // stops loading the video
      video.removeAttribute('src')
      video.load()
      if (url !== source) URL.revokeObjectURL(url)

      resolve(videoWidth && videoHeight ? [videoWidth, videoHeight] : null)
    }
    const timer = setTimeout(done, timeout)

    video.onloadedmetadata = video.onerror = done
    video.preload = 'metadata'
    video.src = url
  })
}

/**
 * Creates the file and adds the size of videos to its meta data
 *
 * @param {Object} variables Mutation variables with disk, input and/or file
 * @param {string|null} lang Language of the page the file is added for
 * @param {string|null} mime MIME type of the file if added by its URL
 * @returns {Promise<Object>} Created file
 */
export async function createFile(variables, lang = null, mime = null) {
  // restricted users can only add files in their languages
  const addLang = variables.input?.lang ? null : useUserStore().addLang(lang)

  if (addLang) {
    variables = { ...variables, input: { ...variables.input, lang: addLang } }
  }

  if ((variables.file?.type || mime)?.startsWith('video/')) {
    const size = await videoSize(variables.file || variables.input.path)

    if (size) {
      const meta = JSON.stringify({ ...parseJson(variables.input?.meta), size })
      variables = { ...variables, input: { ...variables.input, meta } }
    }
  }

  const options = { mutation: ADD_FILE, variables }

  if (variables.file) {
    options.context = { hasUpload: true }
  }

  const response = await apolloClient.mutate(options)

  // a file without ID would be treated as added by the callers
  if (!response.data?.addFile) {
    throw new Error(gettext.$gettext('No data available'))
  }

  return normalizeFile(response.data.addFile)
}

/**
 * Creates the file, invalidates the files lists and shows an error message if adding failed
 *
 * @param {Object} variables Mutation variables with disk, input and/or file
 * @param {string|null} lang Language of the page the file is added for
 * @param {string|null} mime MIME type of the file if added by its URL
 * @returns {Promise<Object|null>} Created file or null if adding failed
 */
export function addFile(variables, lang = null, mime = null) {
  const name = variables.file?.name ?? variables.input?.path

  return createFile(variables, lang, mime)
    .then((item) => {
      invalidateList('files')
      return item
    })
    .catch((error) => {
      useMessageStore().error(gettext.$gettext('Error adding file %{path}', { path: name }), error, variables)
      return null
    })
}

const RELOCATE_FILE = gql`
  mutation ($id: [ID!]!, $disk: FileDisk!) {
    relocateFile(id: $id, disk: $disk) {
      disk
      id
      editor
      updated_at
    }
  }
`

const FETCH_FILE_DISKS = gql`
  query ($id: [ID!]!, $first: Int!) {
    files(filter: { id: $id }, first: $first) {
      data {
        disk
        id
        editor
        updated_at
      }
    }
  }
`

/**
 * Fetches the current disk of the files in batches to stay below the query complexity limit
 *
 * @param {Array<string>} ids File IDs
 * @returns {Promise<Array>} Files with disk, id, editor and updated_at
 */
export function fetchFileDisks(ids) {
  return chunked(ids, PAGE_LIMIT, (id) =>
    apolloClient.query({ query: FETCH_FILE_DISKS, variables: { id, first: id.length }, fetchPolicy: 'no-cache' })
      .then((response) => response.data?.files?.data || [])
  )
}

// IDs of the file references in the data, also of plain ID strings if the known files are passed
export function fileIds(value, files, ids = new Set()) {
  if (typeof value === 'string') {
    if (files?.[value]) ids.add(value)
  } else if (Array.isArray(value)) {
    value.forEach((entry) => fileIds(entry, files, ids))
  } else if (value && typeof value === 'object') {
    if (value.type === 'file' && typeof value.id === 'string' && value.id && (!files || files[value.id])) ids.add(value.id)
    else Object.values(value).forEach((entry) => fileIds(entry, files, ids))
  }
  return ids
}

// IDs of the files referenced in the data
export function references(data) {
  return [...fileIds(data)]
}

// IDs of the files used by the entries and their shared elements
export function usedFiles(entries, elements = {}) {
  // only the data because entries of the "file" type look like file references
  const ids = references(entries.map((entry) => entry.data))
  // other elements can contain a "refid" too
  const shared = entries.flatMap((entry) => (entry.type === 'reference' && elements[entry.refid]?.files) || [])

  return [...new Set([...ids, ...shared.map((file) => file.id)])]
}

export function fileMap(entries) {
  const map = {}
  for (const entry of entries) map[entry.id] = normalizeFile(entry)
  return map
}

export function normalizeFile(data = {}) {
  const item = {
    ...data,
    ...parseJson(data.latest?.data),
    ...parseJson(data.latest?.aux),
    disk: data.disk,
    id: data.id
  }

  for (const field of ['previews', 'description', 'transcription', 'meta']) {
    item[field] = Object.freeze(parseJson(item[field]))
  }

  delete item.__typename
  delete item.latest

  return item
}

export function previewUrl(file) {
  return fileurl(file, Object.values(file.previews || {})[0] ?? file.path)
}

/**
 * Moves the files to the disk in batches to stay below the ID limit of the mutation
 *
 * @param {Array<string>} ids File IDs
 * @param {string} disk Target disk
 * @returns {Promise<Array>} Relocated files
 */
export async function relocateFiles(ids, disk) {
  try {
    return await chunked(ids, PAGE_LIMIT, (id) =>
      apolloClient.mutate({ mutation: RELOCATE_FILE, variables: { id, disk } })
        .then((response) => response.data?.relocateFile || [])
    )
  } finally {
    // other batches may have been relocated if one fails
    invalidateList('files')
  }
}

export function revokeBlob(item) {
  if (item?.path?.startsWith('blob:')) {
    URL.revokeObjectURL(item.path)
  }
}

/**
 * Encodes the canvas content as Blob. canvas.toBlob() passes null if the canvas can't be
 * encoded, e.g. because it's too large, so the promise is rejected in that case.
 *
 * @param {HTMLCanvasElement} canvas Canvas to encode
 * @param {...any} args MIME type and quality passed to canvas.toBlob()
 * @returns {Promise<Blob>} Promise resolving to the encoded image
 */
export function canvasBlob(canvas, ...args) {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error(gettext.$gettext('Canvas can not be encoded'))), ...args)
  })
}

/**
 * Converts a base64-encoded string to a Blob
 *
 * @param {string} base64 Base64-encoded binary data
 * @param {string} mimeType MIME type for the resulting Blob
 * @returns {Blob|null} Blob object or null if input is empty
 */
export function toBlob(base64, mimeType = 'image/png') {
  if (!base64) {
    return null
  }

  const binary = atob(base64)
  const byteArray = new Uint8Array(binary.length)

  for (let i = 0; i < binary.length; i++) {
    byteArray[i] = binary.charCodeAt(i)
  }

  return new Blob([byteArray], { type: mimeType })
}
