import { buildVTT, cueText, parseVTT } from '../../../js/vtt'

describe('vtt', () => {
  describe('cueText()', () => {
    it('removes blank lines and timing arrows', () => {
      expect(cueText(' One\n\n\nTwo --> Three\n')).to.equal('One\nTwo -> Three')
      expect(cueText(null)).to.equal('')
    })
  })

  describe('buildVTT()', () => {
    const vtt = 'WEBVTT\n\n1\n00:00:00.000 --> 00:00:01.000\nHello\n\n2\n00:00:01.000 --> 00:00:02.000\nWorld'

    it('inserts the cleaned translated texts', () => {
      expect(buildVTT(parseVTT(vtt), ['Hallo\n\nDu', 'Welt --> Ende'])).to.equal(
        'WEBVTT\n\n1\n00:00:00.000 --> 00:00:01.000\nHallo\nDu\n\n2\n00:00:01.000 --> 00:00:02.000\nWelt -> Ende'
      )
    })

    it('keeps the original text for empty translations', () => {
      expect(buildVTT(parseVTT(vtt), [' \n\n ', undefined])).to.equal(vtt)
    })
  })
})
