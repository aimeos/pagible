import { h, ref } from 'vue'
import AccessList from '../../../js/views/AccessList.vue'
import AccessRoles from '../../../js/components/AccessRoles.vue'
import CmsModal from '../../../js/components/Modal.vue'
import { close, dismiss, modal } from '../../../js/modal'
import { useMessageStore, useUserStore } from '../../../js/stores'

const stubs = {
  AccessUsers: { template: '<div />' },
  Navigation: { template: '<div />' },
  AppBarControls: { template: '<div />' }
}

// renders the view with the modal host for its dialogs
function mountAccess(apollo = {}, perms = { 'access:view': true, 'access:add': true, 'access:delete': true }, shown = ref(true)) {
  return cy.mount({ render: () => [shown.value ? h(AccessList) : null, h(CmsModal)] }, {
    global: {
      mocks: {
        $apollo: {
          query: cy.stub().resolves({ data: { access: ['admin', 'editor'] } }),
          mutate: cy.stub().resolves({ data: {} }),
          ...apollo
        },
        $route: { name: 'access:view', query: { tab: 'roles' } },
        $router: { replace: cy.stub() }
      },
      stubs,
      plugins: [{
        install() {
          useUserStore().me = { permission: perms }
        }
      }]
    }
  }).then(({ wrapper }) => wrapper.findComponent(AccessList))
}

describe('AccessList', () => {
  afterEach(() => dismiss())

  it('lists the access values', () => {
    const query = cy.stub().resolves({ data: { access: ['admin', 'editor'] } })

    mountAccess({ query }).then((view) => {
      cy.get('.access-roles .item-title').should('have.length', 2)
      cy.get('.access-roles .item-title').first().should('have.text', 'admin')
      cy.then(() => {
        expect(query).to.have.been.calledOnce
        expect(query.firstCall.args[0].fetchPolicy).to.equal('network-only')
        expect(view.vm.loading).to.equal(false)
      })
    })
  })

  it('filters the access values by the search term', () => {
    mountAccess().then(() => {
      cy.get('.access-roles .search input').type('EDI')
      cy.get('.access-roles .item-title').should('have.length', 1).and('have.text', 'editor')
      cy.get('.access-roles .search input').clear().type('none')
      cy.get('.access-roles .notfound').should('contain', 'No entries found')
    })
  })

  it('reports errors when loading the access values', () => {
    mountAccess({ query: cy.stub().rejects(new Error('offline')) }).then((view) => {
      cy.get('.access-roles .notfound').should('exist')
      cy.then(() => {
        expect(view.vm.loading).to.equal(false)
        expect(useMessageStore().queue.at(-1).text).to.contain('Error fetching access roles')
      })
    })
  })

  it('adds a value in the dialog and shows the returned values', () => {
    const mutate = cy.stub().resolves({ data: { addAccess: ['admin', 'editor', 'member'] } })

    mountAccess({ mutate }).then(() => {
      cy.get('.access-roles .btn-add').click()
      cy.contains('.v-dialog:visible .v-toolbar-title', 'Add access value').should('exist')
      cy.then(() => expect(modal.props).to.deep.equal({ items: ['admin', 'editor'] }))

      cy.get('.v-dialog:visible .access-value input').type(' member ')
      cy.get('.v-dialog:visible .btn-add-value').click()

      cy.get('.v-dialog:visible').should('not.exist')
      cy.get('.access-roles .item-title').should('have.length', 3).last().should('have.text', 'member')
      cy.then(() => expect(mutate).to.have.been.calledOnceWith(Cypress.sinon.match({ variables: { value: 'member' } })))
    })
  })

  it('keeps the dialog open with the error if adding fails', () => {
    const mutate = cy.stub().rejects(new Error('denied'))

    mountAccess({ mutate }).then((view) => {
      cy.get('.access-roles .btn-add').click()
      cy.get('.v-dialog:visible .access-value input').type('member')
      cy.get('.v-dialog:visible .btn-add-value').click()

      cy.get('.v-dialog:visible .access-value .v-messages').should('contain', 'Error adding access value')
      cy.then(() => {
        expect(modal.show).to.equal(true)
        expect(view.vm.items).to.deep.equal(['admin', 'editor'])
      })

      // editing the value clears the error
      cy.get('.v-dialog:visible .access-value input').type('s')
      cy.get('.v-dialog:visible .access-value .v-messages').should('not.contain', 'Error adding access value')
    })
  })

  it('disables adding existing and empty values', () => {
    mountAccess().then(() => {
      cy.get('.access-roles .btn-add').click()
      cy.get('.v-dialog:visible .btn-add-value').should('be.disabled')
      cy.get('.v-dialog:visible .access-value input').type('editor')
      cy.get('.v-dialog:visible .btn-add-value').should('be.disabled')
      cy.get('.v-dialog:visible .access-value input').clear().type('   ')
      cy.get('.v-dialog:visible .btn-add-value').should('be.disabled')
      cy.get('.v-dialog:visible .access-value input').clear().type('member')
      cy.get('.v-dialog:visible .btn-add-value').should('not.be.disabled')
    })
  })

  it('closes the dialog without changes', () => {
    const mutate = cy.stub()

    mountAccess({ mutate }).then((view) => {
      cy.get('.access-roles .btn-add').click()
      cy.get('.v-dialog:visible button[aria-label="Close"]').click()
      cy.get('.v-dialog:visible').should('not.exist')
      cy.then(() => {
        expect(mutate).not.to.have.been.called
        expect(view.vm.items).to.deep.equal(['admin', 'editor'])
      })
    })
  })

  it('adds the value with Enter but not while an input method composes it', () => {
    const mutate = cy.stub().resolves({ data: { addAccess: ['admin', 'editor', '編集'] } })

    mountAccess({ mutate }).then(() => {
      cy.get('.access-roles .btn-add').click()
      cy.get('.v-dialog:visible input').type('編集')
        .trigger('keydown', { eventConstructor: 'KeyboardEvent', key: 'Enter', keyCode: 229 })
      // the key up of the confirming Enter looks like a normal one
      cy.get('.v-dialog:visible input').trigger('keyup', { eventConstructor: 'KeyboardEvent', key: 'Enter', keyCode: 13 })
      cy.then(() => expect(mutate).not.to.have.been.called)

      cy.get('.v-dialog:visible input').type('{enter}')
      cy.then(() => expect(mutate).to.have.been.calledOnce)
      cy.get('.access-roles .item-title').should('have.length', 3)
    })
  })

  it('closes the open dialog when the view is left', () => {
    const shown = ref(true)

    mountAccess({}, undefined, shown).then(() => {
      cy.get('.access-roles .btn-add').click()
      cy.then(() => {
        expect(modal.show).to.equal(true)
        shown.value = false
      })
      cy.get('.access-list').should('not.exist')
      cy.then(() => expect(modal.show).to.equal(false))
    })
  })

  it('purges the checked values after confirming', () => {
    const mutate = cy.stub().resolves({ data: { deleteAccess: ['admin'] } })

    mountAccess({ mutate }).then((view) => {
      cy.get('.access-roles .items .v-checkbox-btn').should('have.length', 2).last().click()
      cy.get('.access-roles .btn-delete').click()
      cy.then(() => {
        expect(modal.props.items).to.deep.equal([{ name: 'editor' }])
        close(true)
      })
      cy.get('.access-roles .item-title').should('have.length', 1)
      cy.then(() => {
        expect(mutate).to.have.been.calledOnceWith(Cypress.sinon.match({ variables: { values: ['editor'] } }))
        expect([...view.findComponent(AccessRoles).vm.checked]).to.deep.equal([])
      })
    })
  })

  it('selects all shown values and keeps them if purging is cancelled', () => {
    const mutate = cy.stub()

    mountAccess({ mutate }).then((view) => {
      cy.get('.access-roles .bulk .v-checkbox-btn input').click()
      cy.then(() => expect(view.findComponent(AccessRoles).vm.selection).to.deep.equal(['admin', 'editor']))
      cy.get('.access-roles .btn-delete').click()
      cy.then(() => close(false))
      cy.then(() => {
        expect(mutate).not.to.have.been.called
        expect(view.vm.items).to.deep.equal(['admin', 'editor'])
      })
      cy.get('.access-roles .bulk .v-checkbox-btn input').click()
      cy.get('.access-roles .btn-delete').should('not.exist')
    })
  })

  it('hides the add and purge actions without permissions', () => {
    mountAccess({}, { 'access:view': true }).then(() => {
      cy.get('.access-roles .item-title').should('have.length', 2)
      cy.get('.access-roles .btn-add').should('not.exist')
      cy.get('.access-roles .items .v-checkbox-btn').should('not.exist')
      cy.get('.access-roles .bulk .v-checkbox-btn').should('have.css', 'visibility', 'hidden')
    })
  })

  it('shows the tabs only with access to the roles and users', () => {
    mountAccess({}, { 'access:view': true, 'user:access': true }).then(() => {
      cy.get('.subtabs .v-tab').should('have.length', 2)
    })
  })

  it('purges only the checked values matching the search term', () => {
    cy.mount(AccessRoles, {
      props: { items: ['editor', 'admin'] },
      global: {
        plugins: [{
          install() {
            useUserStore().me = { permission: { 'access:delete': true } }
          }
        }]
      }
    }).then(({ wrapper }) => {
      const roles = wrapper.findComponent(AccessRoles).vm

      roles.checked = new Set(['editor', 'admin'])
      roles.term = 'edit'
      roles.remove()

      expect(roles.selection).to.deep.equal(['editor'])
      expect(modal.props.items).to.deep.equal([{ name: 'editor' }])
      close(false)
    })
  })

  it('shows the users tab without redirecting if the roles are not accessible', () => {
    const replace = cy.stub()
    const query = cy.stub().resolves({ data: {} })

    cy.mount(AccessList, {
      global: {
        mocks: {
          $apollo: { query },
          $route: { name: 'access:view', query: { tab: 'roles' } },
          $router: { replace }
        },
        stubs: {
          AccessUsers: { template: '<div />' },
          Navigation: { template: '<div />' },
          AppBarControls: { template: '<div />' }
        },
        plugins: [{
          install() {
            useUserStore().me = { permission: { 'user:create': true } }
          }
        }]
      }
    }).then(({ wrapper }) => {
      const view = wrapper.findComponent(AccessList).vm

      expect(replace).not.to.have.been.called
      expect(view.activeTab).to.equal('users')
      expect(view.loading).to.equal(false)
      expect(query).not.to.have.been.called
    })
  })
})

