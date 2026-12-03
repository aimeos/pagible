import { detailVariants } from '../../../js/variants'

describe('detailVariants', () => {
  describe('langParam', () => {
    it('sends the variant language only with several languages', () => {
      const langParam = detailVariants.computed.langParam

      expect(langParam.call({ langs: [{ code: 'en' }], variantLang: 'en' })).to.be.null
      expect(langParam.call({ langs: [{ code: 'en' }, { code: 'de' }], variantLang: 'de' })).to.equal('de')
    })
  })

  describe('switchLang()', () => {
    it('starts no second switch while saving the changes', () => {
      let resolve
      const vm = {
        hasChanged: true,
        switching: false,
        variantLang: 'en',
        user: { canLang: () => true },
        messages: { denied: cy.stub() },
        saveItem: cy.stub().returns(new Promise((r) => (resolve = r))),
        saveOnce: (fcn, quiet) => fcn(quiet)
      }
      vm.switchLang = detailVariants.methods.switchLang.bind(vm)

      const first = vm.switchLang({ code: 'de', state: 'current' })
      vm.switchLang({ code: 'de', state: 'current' })

      expect(vm.switching).to.be.true
      expect(vm.saveItem).to.have.been.calledOnce
      resolve(false)

      return first.then(() => {
        expect(vm.switching).to.be.false
      })
    })
  })

  describe('translate()', () => {
    function translator(canLang = () => true) {
      return {
        hasChanged: true,
        destroyed: false,
        item: { id: '1', lang: 'de' },
        user: { can: () => true, canLang },
        messages: { denied: cy.stub(), error: cy.stub() },
        translationStore: { queue: cy.stub().resolves(null), poll: cy.stub() },
        save: cy.stub().resolves(true),
        $gettext: (msg) => msg
      }
    }

    it('denies translating without the save permission of the language', () => {
      const vm = translator((perm, lang) => lang !== 'de')

      return detailVariants.methods.translate.call(vm).then(() => {
        expect(vm.messages.denied).to.have.been.calledOnce
        expect(vm.save).not.to.have.been.called
      })
    })

    it('queues no translation if the view was left while saving', () => {
      const vm = translator()
      vm.save = cy.stub().callsFake(() => {
        vm.destroyed = true
        return Promise.resolve(true)
      })

      return detailVariants.methods.translate.call(vm).then(() => {
        expect(vm.translationStore.queue).not.to.have.been.called
      })
    })
  })
})
