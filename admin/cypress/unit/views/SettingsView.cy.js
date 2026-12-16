import { h } from 'vue'
import SettingsView from '../../../js/views/SettingsView.vue'
import NumberField from '../../../js/fields/Number.vue'
import StringField from '../../../js/fields/String.vue'
import { useLanguageStore, useMessageStore, useUserStore, useViewStack } from '../../../js/stores'

const stubs = {
  // buttons emitting the filter values of the sidebar items
  AsideList: {
    props: ['content'],
    emits: ['update:filter'],
    render() {
      return h('div', { class: 'aside-stub' }, this.content.flatMap((group) => group.items.map((item) => {
        return h('button', { 'data-state': item.value.state ?? 'all', onClick: () => this.$emit('update:filter', { ...item.value }) }, item.count)
      })))
    }
  },
  ListAppBar: { template: '<div><slot /></div>' },
  Navigation: { template: '<div />' }
}

// GraphQL returns the JSON scalars as encoded strings
const item = (group, key, field, value, def, overridden = false) => ({
  group,
  key,
  field: JSON.stringify(field),
  value: JSON.stringify(value),
  default: JSON.stringify(def),
  overridden
})

const items = () => [
  item('core', 'cms.token', { type: 'string', secret: true, label: 'Token' }, false, false),
  item('core', 'cms.navdepth', { type: 'number', min: 1, max: 10, label: 'Navigation depth' }, 5, 2, true),
  item(
    'ai',
    'cms.ai.write',
    {
      type: 'composite',
      label: 'write',
      fields: {
        model: { type: 'string', label: 'Model', max: 5 },
        api_key: { type: 'string', secret: true, label: 'API key' }
      }
    },
    { model: 'gpt-5', api_key: true },
    { model: 'gemini', api_key: false },
    true
  )
]

// settings are closed after loading
const expand = (key) => cy.get(`[data-key="${key}"] .v-expansion-panel-title`).click('left')

function mountSettings(apollo = {}, perms = { 'setting:view': true, 'setting:save': true }, me = {}) {
  return cy
    .mount(SettingsView, {
      global: {
        mocks: {
          $apollo: {
            query: cy.stub().resolves({ data: { cmsSettings: items() } }),
            mutate: cy.stub().resolves({ data: { saveCmsSettings: items() } }),
            ...apollo
          }
        },
        stubs,
        plugins: [
          {
            install(app) {
              // field components are registered globally by the app
              app.component('Number', NumberField).component('String', StringField)
              useUserStore().me = { permission: perms, ...me }
            }
          }
        ]
      }
    })
    .then(({ wrapper }) => wrapper.findComponent(SettingsView))
}

describe('SettingsView', () => {
  it('lists the settings by group with their state', () => {
    const query = cy.stub().resolves({ data: { cmsSettings: items() } })

    mountSettings({ query }).then((view) => {
      cy.get('[data-group]').should('have.length', 2)
      cy.get('[data-group="core"] [data-key]').should('have.length', 2)
      cy.get('[data-key="cms.navdepth"] .state').should('contain', 'Custom')
      cy.get('[data-key="cms.token"] .state').should('contain', 'Default')
      cy.get('[data-key="cms.navdepth"] input').should('have.value', '5')
      cy.get('[data-key="cms.ai.write"] [data-code="model"] textarea').should('have.value', 'gpt-5')
      cy.get('.btn-save').should('be.disabled')
      cy.then(() => {
        expect(query.firstCall.args[0].fetchPolicy).to.equal('network-only')
        expect(view.vm.items[1].field.type).to.equal('number')
      })
    })
  })

  it('shows the groups as tabs with core first', () => {
    mountSettings().then(() => {
      cy.get('[data-tab]').then((tabs) => {
        expect([...tabs].map((tab) => tab.dataset.tab)).to.deep.equal(['core', 'ai'])
      })
      cy.get('[data-group="core"]').should('be.visible')
      cy.get('[data-group="ai"]').should('not.be.visible')
      // settings are sorted by their label
      cy.get('[data-group="core"] [data-key]').then((list) => {
        expect([...list].map((el) => el.dataset.key)).to.deep.equal(['cms.navdepth', 'cms.token'])
      })

      cy.get('[data-tab="ai"]').click()
      cy.get('[data-group="ai"]').should('be.visible')
      cy.get('[data-group="core"]').should('not.be.visible')

      // unsaved and invalid values are flagged on the tab of their group
      expand('cms.ai.write')
      cy.get('[data-key="cms.ai.write"] [data-code="model"] textarea').type('-x')
      cy.get('[data-tab="ai"]').should('have.class', 'changed').and('have.class', 'error')
      cy.get('[data-tab="core"]').should('not.have.class', 'changed').and('not.have.class', 'error')
      // and on the setting itself
      cy.get('[data-key="cms.ai.write"]').should('have.class', 'changed').and('have.class', 'error')
    })
  })

  it('shows the settings closed and expands them', () => {
    mountSettings().then(() => {
      cy.get('[data-key="cms.navdepth"] input').should('not.be.visible')
      expand('cms.navdepth')
      cy.get('[data-key="cms.navdepth"] input').should('be.visible')
      cy.get('[data-key="cms.token"] input').should('not.be.visible')
      expand('cms.navdepth')
      cy.get('[data-key="cms.navdepth"] input').should('not.be.visible')
    })
  })

  it('filters the settings by state and search term', () => {
    mountSettings().then(() => {
      cy.get('.aside-stub button').then((buttons) => {
        const counts = Object.fromEntries([...buttons].map((button) => [button.dataset.state, button.textContent]))
        expect(counts).to.deep.equal({ all: '3', custom: '2', default: '1', unsaved: '0', invalid: '0' })
      })

      cy.get('[data-state="custom"]').click()
      cy.get('[data-key="cms.navdepth"]').should('be.visible')
      cy.get('[data-key="cms.token"]').should('not.be.visible')

      // groups without matching settings are hidden
      cy.get('[data-state="unsaved"]').click()
      cy.get('[data-tab]').should('not.exist')
      cy.contains('No matching settings').should('be.visible')

      cy.get('[data-state="all"]').click()
      cy.get('.search input').type('TOK')
      cy.get('[data-tab]').should('have.length', 1)
      cy.get('[data-key="cms.token"]').should('be.visible')
      cy.get('[data-key="cms.navdepth"]').should('not.be.visible')
    })
  })

  it('never shows secrets and keeps saved ones unless replaced or removed', () => {
    mountSettings().then((view) => {
      cy.get('[data-tab="ai"]').click()
      expand('cms.ai.write')
      cy.get('[data-key="cms.ai.write"] [data-code="api_key"] input')
        .should('have.value', '')
        .and('have.attr', 'placeholder')
        .and('contain', 'Saved')
      // the inherited secret of the configuration can't be removed
      cy.get('[data-key="cms.token"] .btn-remove').should('not.exist')

      cy.get('[data-key="cms.ai.write"] [data-code="api_key"] input').type('new')
      cy.then(() => expect(view.vm.edits['cms.ai.write']).to.deep.equal({ model: 'gpt-5', api_key: 'new' }))

      cy.get('[data-key="cms.ai.write"] [data-code="api_key"] input').clear()
      cy.then(() => expect(view.vm.edits['cms.ai.write'].api_key).to.equal(true))

      cy.get('[data-key="cms.ai.write"] .btn-remove').click()
      cy.then(() => expect(view.vm.edits['cms.ai.write'].api_key).to.equal(false))
    })
  })

  it('saves the changed and reset settings', () => {
    const mutate = cy.stub().resolves({ data: { saveCmsSettings: items() } })

    mountSettings({ mutate }).then((view) => {
      expand('cms.token')
      cy.get('[data-key="cms.token"] input').type('secret')
      cy.get('[data-key="cms.navdepth"] .btn-reset').click()
      cy.get('[data-key="cms.navdepth"] .state').should('contain', 'Default')
      cy.then(() => expect(useViewStack().base.dirty).to.equal(true))

      cy.get('.btn-save').should('not.be.disabled').click()

      cy.then(() => {
        const input = JSON.parse(mutate.firstCall.args[0].variables.input)
        expect(input).to.deep.equal({ 'cms.token': 'secret', 'cms.navdepth': null })
        expect(view.vm.edits).to.deep.equal({})
        expect(useViewStack().base.dirty).to.equal(false)
        expect(useMessageStore().queue.at(-1).text).to.contain('Settings saved')
      })
    })
  })

  it('updates the content languages after saving', () => {
    const field = { type: 'string', label: 'Languages' }
    const saved = [...items(), item('core', 'cms.locales', field, 'de, lb:de|fr,de', 'en', true)]
    const mutate = cy.stub().resolves({ data: { saveCmsSettings: saved } })

    mountSettings({ mutate }).then(() => {
      expand('cms.token')
      cy.get('[data-key="cms.token"] input').type('secret')
      cy.get('.btn-save').click()

      cy.then(() => expect(useLanguageStore().available).to.deep.equal(['de', 'lb']))
    })
  })

  it('keeps the changes if saving fails', () => {
    const mutate = cy.stub().rejects(new Error('invalid'))

    mountSettings({ mutate }).then((view) => {
      expand('cms.token')
      cy.get('[data-key="cms.token"] input').type('secret')
      cy.get('.btn-save').click()

      cy.then(() => {
        expect(view.vm.edits).to.deep.equal({ 'cms.token': 'secret' })
        expect(useMessageStore().queue.at(-1).text).to.contain('Error saving settings')
      })
    })
  })

  it('is read only without save permission or for restricted users', () => {
    for (const [perms, me] of [
      [{ 'setting:view': true }, {}],
      [{ 'setting:view': true, 'setting:save': true }, { langs: ['en'] }]
    ]) {
      mountSettings({}, perms, me).then(() => {
        cy.get('[data-key="cms.navdepth"]').should('exist')
        cy.get('.btn-save').should('not.exist')
        cy.get('.btn-reset').should('not.exist')
        cy.get('.btn-remove').should('not.exist')
      })
    }
  })
})
