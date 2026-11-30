import { translate, write } from '../../../js/ai'
import { apolloClient } from '../../../js/graphql'
import { useMessageStore, useUserStore } from '../../../js/stores'

describe('ai', () => {
  it('resolves translate() to null without permission', () => {
    const messages = useMessageStore()
    const result = translate(['Hello'], 'de')

    expect(result).to.be.instanceOf(Promise)

    return result.then((value) => {
      expect(value).to.be.null
      expect(messages.queue.some((msg) => msg.text === 'Permission denied')).to.be.true
    })
  })

  it('resolves translate() to null without target language', () => {
    const messages = useMessageStore()
    cy.stub(useUserStore(), 'can').returns(true)

    return translate(['Hello'], '').then((value) => {
      expect(value).to.be.null
      expect(messages.queue.some((msg) => msg.text === 'Target language is required')).to.be.true
    })
  })

  it('resolves write() to null without permission', () => {
    const result = write('Some text')

    expect(result).to.be.instanceOf(Promise)

    return result.then((value) => {
      expect(value).to.be.null
    })
  })

  it('resolves write() to null without prompt', () => {
    const messages = useMessageStore()
    cy.stub(useUserStore(), 'can').returns(true)

    return write(null).then((value) => {
      expect(value).to.be.null
      expect(messages.queue.some((msg) => msg.text === 'Prompt is required for generating text')).to.be.true
    })
  })

  it('unquotes multi-line answers of write() and resolves empty ones to null', () => {
    cy.stub(useUserStore(), 'can').returns(true)
    const mutate = cy.stub(apolloClient, 'mutate')
    mutate.onFirstCall().resolves({ data: { write: '"Line 1\nLine 2"' } })
    mutate.onSecondCall().resolves({ data: { write: '' } })

    return write('Some text').then((value) => {
      expect(value).to.equal('Line 1\nLine 2')
      return write('Some text')
    }).then((value) => {
      expect(value).to.be.null
    })
  })
})
