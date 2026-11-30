/**
 * @license MIT, https://opensource.org/license/mit
 */

/**
 * Splits WebVTT content into blocks which are kept as they are (header, NOTE, STYLE, REGION)
 * and cues whose identifier and timing line are kept while their text is translated
 *
 * @param {string} text WebVTT content
 * @returns {Array<Object>} Blocks as { keep } or cues as { head, text }
 */
export function parseVTT(text) {
  return text
    .replace(/\r\n?/g, '\n')
    .split(/\n[ \t]*\n/)
    .filter((block) => block.trim() !== '')
    .map((block) => {
      const lines = block.split('\n')
      const idx = lines.findIndex((line) => line.includes('-->'))

      if (idx < 0 || /^(WEBVTT|NOTE|STYLE|REGION)\b/.test(lines[0])) {
        return { keep: block }
      }

      return { head: lines.slice(0, idx + 1).join('\n'), text: lines.slice(idx + 1).join('\n') }
    })
}

/**
 * Rebuilds the WebVTT content with the translated texts of the cues which have a text
 *
 * @param {Array<Object>} blocks Blocks returned by parseVTT()
 * @param {Array<string>} texts Translated texts of the cues with a text in the same order
 * @returns {string} WebVTT content
 */
export function buildVTT(blocks, texts) {
  let idx = 0

  return blocks
    .map((block) => {
      if (block.keep !== undefined) return block.keep
      return block.text ? `${block.head}\n${cueText(texts[idx++]) || block.text}` : block.head
    })
    .join('\n\n')
}

/**
 * Removes blank lines which end a cue and "-->" which starts a timing line from a cue text
 *
 * @param {string|null|undefined} text Cue text
 * @returns {string} Cleaned cue text
 */
export function cueText(text) {
  return String(text ?? '')
    .replace(/-->/g, '->')
    .replace(/\n\s*\n/g, '\n')
    .trim()
}
