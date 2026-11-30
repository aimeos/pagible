/**
 * @license MIT, https://opensource.org/license/mit
 */

import { ucfirst } from './utils'

// Lazy glob of all field SFCs. The keys (paths) are available synchronously
// without importing the components, so they can be used to build the registry
// and the allowlist below at module-evaluation time.
const modules = import.meta.glob('@/fields/*.vue')

// Map of the field component names to their async loaders
const loaders = Object.fromEntries(
  Object.entries(modules).map(([path, loader]) => [
    path.split('/').at(-1).replace(/\.vue$/, ''),
    loader
  ])
)

// media field types rendered by the File field
const ALIASES = ['Audio', 'Image', 'Media', 'Video']

/**
 * Map of registered field component name (e.g. "Text") to its async loader.
 *
 * The media fields are aliases of the File field which uses the schema type as profile.
 * Used by main.js to register the field components globally.
 */
export const fieldComponents = {
  ...loaders,
  ...Object.fromEntries(ALIASES.map((name) => [name, loaders.File]))
}

/**
 * Set of valid field component names, derived from the same glob that registers
 * them. Used to allowlist the dynamic `<component :is="...">` field rendering so
 * an unknown or hostile field type cannot resolve to a native HTML element.
 */
const fieldTypes = new Set(Object.keys(fieldComponents))

/** Field components supporting private file storage controlled by page access. */
export const protectTypes = new Set(['File', 'Images', ...ALIASES])

/** Field components rendering the `hint` config option themselves as Vuetify input hint. */
export const hintTypes = new Set([
  'Autocomplete', 'Checkbox', 'Color', 'Combobox', 'Date', 'Html', 'Number', 'Plaintext',
  'Radio', 'Range', 'Select', 'Slider', 'String', 'Switch', 'Url'
])

/** Registered field component name for the schema field type, "Hidden" for unknown types. */
export const toName = (type) => {
  const name = ucfirst(type)
  return fieldTypes.has(name) ? name : 'Hidden'
}
