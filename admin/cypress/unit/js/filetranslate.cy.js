import { fileTranslate } from '../../../js/filetranslate'

describe('fileTranslate', () => {
  it('translates nothing if the item has no texts', () => {
    const vm = {
      item: {},
      readonly: false,
      user: { can: () => true },
      messages: { denied: cy.stub(), error: cy.stub() },
      $emit: cy.stub()
    }

    return fileTranslate.methods.translateMap.call(vm, 'description').then((texts) => {
      expect(texts).to.deep.equal({})
      expect(vm.$emit).not.to.have.been.called
      expect(vm.messages.error).not.to.have.been.called
    })
  })
})
