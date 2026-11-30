import { h, KeepAlive, ref } from 'vue'
import PageList from '../../../js/views/PageList.vue'
import { CHANGED, emit } from '../../../js/echo'
import { useDrawerStore, useLanguageStore, useSettingStore, useUserStore } from '../../../js/stores'

const stubs = {
  PageListItems: { template: '<div class="page-list-items-stub" />' },
  Navigation: { template: '<div class="navigation-stub" />' },
  AsideList: { template: '<div class="aside-list-stub" />' },
  AppBarControls: { render: () => h('div', { class: 'controls-stub' }) },
}

function mountPageList(perms = {}) {
  return cy.mount(PageList, {
    props: { type: 'page' },
    global: {
      stubs,
      plugins: [{
        install() {
          const user = useUserStore()
          user.me = { permission: perms, email: 'test@test.com' }
        }
      }],
    },
  })
}

describe('PageList', () => {
  it('renders the page list view', () => {
    mountPageList()
    cy.get('.v-app-bar').should('exist')
  })

  it('shows "Pages" in the app bar title', () => {
    mountPageList()
    cy.get('.v-app-bar-title').should('contain', 'Pages')
  })

  it('renders the navigation toggle button', () => {
    mountPageList()
    cy.get('.v-app-bar button').first().should('exist')
  })

  it('renders the AppBarControls stub', () => {
    mountPageList()
    cy.get('.controls-stub').should('exist')
  })

  it('renders the PageListItems stub', () => {
    mountPageList()
    cy.get('.page-list-items-stub').should('exist')
  })

  it('shows AI prompt textarea when page:chat permission is granted', () => {
    mountPageList({ 'page:chat': true })
    cy.get('.prompt').should('exist')
  })

  it('hides AI prompt textarea without page:chat permission', () => {
    mountPageList({})
    cy.get('.prompt').should('not.exist')
  })

  it('initializes filter from settings', () => {
    cy.mount(PageList, {
      props: { type: 'page' },
      global: {
        stubs,
        plugins: [{
          install() {
            const user = useUserStore()
            user.me = {
              permission: {},
              email: 'test@test.com',
              settings: { page: { filter: { view: 'list', publish: 'DRAFT' } } }
            }
          }
        }],
      },
    }).then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageList).vm
      expect(vm.filter.view).to.equal('list')
      expect(vm.filter.publish).to.equal('DRAFT')
      expect(vm.filter.trashed).to.equal('WITHOUT')
    })
  })

  it('uses default filter when settings is null', () => {
    mountPageList().then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageList).vm
      expect(vm.filter.view).to.equal('tree')
      expect(vm.filter.trashed).to.equal('WITHOUT')
      expect(vm.filter.publish).to.be.null
    })
  })

  describe('translation filter', () => {
    // the view is cached by keep-alive, toggling "show" deactivates and activates it
    function mountLangs(query, aside = true) {
      const show = ref(true)
      const host = {
        render: () => h(KeepAlive, null, [show.value ? h(PageList, { type: 'page' }) : h('div')])
      }

      return cy.mount(host, {
        global: {
          stubs,
          mocks: { $apollo: { query } },
          plugins: [{
            install() {
              useDrawerStore().aside = aside
              useLanguageStore().available = ['en', 'de']
              const user = useUserStore()
              user.me = { permission: { 'page:view': true }, email: 'test@test.com', settings: { page: { lang: 'de' } } }
            }
          }],
        },
      }).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageList).vm
        const toggle = (val) => { show.value = val }
        return { counts: vm.counts, changed: (frequent) => vm.changed(frequent), toggle }
      })
    }

    it('shows the translation states with their counts of the current language', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 2, missing: 3, ai: 1 }] } })

      mountLangs(query).then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageList).vm

        cy.wrap(null).should(() => {
          expect(query).to.have.been.calledWithMatch({ variables: { langs: ['de'] }, fetchPolicy: 'no-cache' })
          const group = vm.asideContent.find((group) => group.key === 'translation')
          expect(group.items.map((item) => item.value.translation)).to.deep.equal([null, 'stale', 'missing', 'ai'])
          expect(group.items.map((item) => item.count)).to.deep.equal([undefined, 2, 3, 1])
        })
      })
    })

    it('refetches the counts when the language changes', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query).then(() => {
        useSettingStore().saveData('page', 'lang', 'en')
        cy.wrap(null).should(() => {
          expect(query).to.have.been.calledWithMatch({ variables: { langs: ['en'] } })
        })
      })
    })

    it('fetches the counts only when the aside is opened', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query, false).then(({ counts, changed }) => {
        useSettingStore().saveData('page', 'lang', 'en')
        cy.wait(600).then(() => {
          expect(query).not.to.have.been.called
          expect(counts.outdated).to.equal(true)
          useDrawerStore().aside = true
        })
        cy.wrap(null).should(() => {
          expect(query).to.have.been.calledOnce
          expect(query).to.have.been.calledWithMatch({ variables: { langs: ['en'] } })
        })
      })
    })

    it('collapses bursts of changes into one query', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query).then(({ counts, changed }) => {
        changed()
        changed()
        changed()
        cy.wait(600).then(() => {
          expect(query).to.have.been.calledOnce
        })
      })
    })

    it('refreshes the counts on page changes at most every 15 seconds', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      cy.clock(Date.now(), ['setTimeout', 'clearTimeout', 'Date'])
      mountLangs(query).then(({ counts, changed }) => {
        cy.tick(500).then(() => {
          expect(query).to.have.been.calledOnce
          // the counts have just been fetched, so frequent changes wait
          emit('page', CHANGED, { id: 'page-1' })
          changed(true)
        })
        cy.tick(10000).then(() => {
          expect(query).to.have.been.calledOnce
        })
        cy.tick(5000).then(() => {
          expect(query).to.have.been.calledTwice
          expect(query.secondCall).to.have.been.calledWithMatch({ variables: { langs: ['de'], cached: true } })
        })
      })
    })

    it('refreshes the counts at once after other changes while throttled', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      cy.clock(Date.now(), ['setTimeout', 'clearTimeout', 'Date'])
      mountLangs(query).then(({ counts, changed }) => {
        cy.tick(500).then(() => {
          expect(query).to.have.been.calledOnce
          changed(true)
          changed()
        })
        cy.tick(500).then(() => {
          expect(query).to.have.been.calledTwice
          expect(query.secondCall).to.have.been.calledWithMatch({ variables: { cached: false } })
        })
        cy.tick(20000).then(() => {
          expect(query).to.have.been.calledTwice
        })
      })
    })

    it('does not refetch the counts after returning without changed pages', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query).then(({ counts, changed, toggle }) => {
        cy.wrap(null).should(() => expect(query).to.have.been.calledOnce)
        cy.then(() => toggle(false))
        cy.then(() => toggle(true))
        cy.wait(600).then(() => {
          expect(query).to.have.been.calledOnce
          expect(counts.outdated).to.equal(false)
        })
      })
    })

    it('refetches the counts after returning when pages changed while inactive', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query).then(({ counts, changed, toggle }) => {
        cy.wrap(null).should(() => expect(query).to.have.been.calledOnce)
        cy.then(() => toggle(false))
        cy.then(() => emit('page', CHANGED, { id: 'page-1' }))
        cy.wait(600).then(() => {
          expect(query).to.have.been.calledOnce
          expect(counts.outdated).to.equal(true)
          toggle(true)
        })
        cy.wrap(null).should(() => expect(query).to.have.been.calledTwice)
      })
    })

    it('cancels a pending query when deactivated and repeats it after returning', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query).then(({ counts, changed, toggle }) => {
        cy.wrap(null).should(() => expect(query).to.have.been.calledOnce)
        cy.then(() => {
          changed()
          toggle(false)
        })
        cy.wait(600).then(() => {
          expect(query).to.have.been.calledOnce
          expect(counts.outdated).to.equal(true)
          toggle(true)
        })
        cy.wrap(null).should(() => expect(query).to.have.been.calledTwice)
      })
    })

    it('refreshes the counts when the list reports changed pages', () => {
      const query = cy.stub().resolves({ data: { pageTranslationStates: [{ stale: 0, missing: 0, ai: 0 }] } })

      mountLangs(query).then(() => {
        cy.wrap(null).should(() => expect(query).to.have.been.calledOnce)
        cy.then(() => Cypress.vueWrapper.findComponent(stubs.PageListItems).vm.$emit('changed'))
        cy.wrap(null).should(() => expect(query).to.have.been.calledTwice)
      })
    })

    it('hides the translation filter with one language', () => {
      mountPageList().then(() => {
        const vm = Cypress.vueWrapper.findComponent(PageList).vm
        expect(vm.asideContent.find((group) => group.key === 'translation')).to.equal(undefined)
        expect(vm.view.defaults.translation).to.equal(null)
      })
    })
  })

  it('opens pages in their shown language', () => {
    const push = cy.stub()

    cy.mount(PageList, {
      props: { type: 'page' },
      global: { stubs, mocks: { $router: { push } } }
    }).then(() => {
      const vm = Cypress.vueWrapper.findComponent(PageList).vm

      vm.open({ id: 'p1', lang: 'de' })
      vm.open({ id: 'p2' })

      expect(push.firstCall).to.have.been.calledWith({ name: 'page:detail', params: { id: 'p1' }, query: { lang: 'de' } })
      expect(push.secondCall).to.have.been.calledWith({ name: 'page:detail', params: { id: 'p2' }, query: {} })
    })
  })
})
