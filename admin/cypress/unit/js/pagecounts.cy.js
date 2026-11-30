import { RECONNECT, emit } from '../../../js/echo'
import { pageCounts } from '../../../js/pagecounts'

function counter(props = {}) {
  const vm = {
    counts: pageCounts.data().counts,
    countLang: 'en',
    drawer: { aside: true },
    languages: { available: ['en', 'de'] },
    user: { can: () => true },
    messages: { error: cy.stub() },
    $gettext: (msg) => msg,
    $apollo: { query: cy.stub().resolves({ data: { pageTranslationStates: [{ lang: 'en' }] } }) },
    ...props
  }

  for (const [name, fn] of Object.entries(pageCounts.methods)) {
    vm[name] = fn.bind(vm)
  }

  pageCounts.created.call(vm)
  return vm
}

describe('pageCounts', () => {
  let vm

  afterEach(() => vm && pageCounts.beforeUnmount.call(vm))

  it('refreshes the counts throttled after pages are changed by other editors', () => {
    cy.clock().then((clock) => {
      vm = counter()
      clock.tick(400)
      expect(vm.$apollo.query).to.have.been.calledOnce

      // moving pages doesn't change the translation states
      emit('page', 'moved', { id: 'p1' })
      clock.tick(15000)
      expect(vm.$apollo.query).to.have.been.calledOnce

      emit('page', 'published', { id: 'p1' })
      clock.tick(15000)
      expect(vm.$apollo.query).to.have.been.calledTwice
      expect(vm.$apollo.query.secondCall.args[0].variables.cached).to.equal(true)
    })
  })

  it('refreshes the counts without throttling after a reconnect', () => {
    cy.clock().then((clock) => {
      vm = counter()
      clock.tick(400)

      emit('page', RECONNECT)
      clock.tick(400)
      expect(vm.$apollo.query).to.have.been.calledTwice
      expect(vm.$apollo.query.secondCall.args[0].variables.cached).to.equal(false)
    })
  })

  it('skips the throttled refresh after the aside is closed', () => {
    cy.clock().then((clock) => {
      vm = counter()
      clock.tick(400)

      emit('page', 'saved', { id: 'p1' })
      vm.drawer.aside = false
      clock.tick(15000)

      expect(vm.$apollo.query).to.have.been.calledOnce
      expect(vm.counts.outdated).to.equal(true)
    })
  })
})
