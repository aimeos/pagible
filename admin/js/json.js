/**
 * @license MIT, https://opensource.org/license/mit
 */

export const UNSAFE_KEYS = ['__proto__', 'constructor', 'prototype']

/**
 * Parses a JSON string, strips prototype-polluting keys and freezes the result.
 */
export function frozenParse(str) {
  return Object.freeze(safeParse(str) || {})
}

/**
 * Parses a JSON string or sanitizes an already parsed value, e.g. GraphQL JSON scalars
 */
export function parseJson(value) {
  return typeof value === 'string' ? safeParse(value) : sanitize(value || {})
}

/**
 * Parses a JSON string while stripping prototype-polluting keys.
 */
export function safeParse(str, fallback = {}) {
  try {
    return (
      JSON.parse(str || 'null', (key, value) =>
        UNSAFE_KEYS.includes(key) ? undefined : value
      ) ?? fallback
    )
  } catch {
    return fallback
  }
}

/**
 * Recursively removes prototype-polluting keys from an already-parsed value.
 */
export function sanitize(value) {
  if (Array.isArray(value)) {
    return value.map(sanitize)
  }

  if (value && typeof value === 'object') {
    const out = {}
    for (const key in value) {
      if (!UNSAFE_KEYS.includes(key) && Object.prototype.hasOwnProperty.call(value, key)) {
        out[key] = sanitize(value[key])
      }
    }
    return out
  }

  return value
}
