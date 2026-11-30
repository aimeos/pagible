import { h, nextTick, reactive } from 'vue'
import ListActions from '../../../js/components/ListActions.vue'
import TableField from '../../../js/fields/Table.vue'
import TableRow from '../../../js/components/TableRow.vue'

describe('Table', () => {
  it('renders a table', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b'], ['c', 'd']], config: {} },
    })
    cy.get('table').should('exist')
  })

  it('renders textareas for each cell', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b'], ['c', 'd']], config: {} },
    })
    cy.get('tbody .v-textarea').should('have.length', 4)
  })

  it('renders columns found after a shorter first row', () => {
    cy.mount(TableField, {
      props: { modelValue: [['heading'], ['a', 'b']], config: {} },
    })
    cy.get('tbody .v-textarea').should('have.length', 4)
    cy.get('tbody tr')
      .eq(1)
      .find('.v-textarea')
      .eq(1)
      .find('textarea:not(.v-textarea__sizer)')
      .should('have.value', 'b')
  })

  it('displays cell values in textareas', () => {
    cy.mount(TableField, {
      props: { modelValue: [['hello', 'world']], config: {} },
    })
    cy.get('tbody textarea').first().should('have.value', 'hello')
    cy.get('tbody textarea').last().should('have.value', 'world')
  })

  it('renders rows matching the modelValue length', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a'], ['b'], ['c']], config: {} },
    })
    cy.get('tbody tr').should('have.length', 3)
  })

  it('renders column headers matching column count', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b', 'c']], config: {} },
    })
    // column header row has: empty td + col tds + empty td
    // col-handle buttons count matches real columns
    cy.get('.col-handle').should('have.length', 3)
  })

  it('emits update:modelValue with default when modelValue is empty', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(TableField, {
      props: { modelValue: [], config: {}, 'onUpdate:modelValue': onUpdate },
    })
    cy.get('@update').should('have.been.calledWith', [['']])
  })

  it('emits update:modelValue with config.default when modelValue is empty', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(TableField, {
      props: {
        modelValue: [],
        config: { default: [['x', 'y']] },
        'onUpdate:modelValue': onUpdate,
      },
    })
    cy.get('@update').should('have.been.calledWith', [['x', 'y']])
  })

  it('renders an empty table if the value is null', () => {
    cy.mount(TableField, {
      props: { modelValue: null, config: {}, readonly: true },
    })
    cy.get('table').should('exist')
    cy.get('tbody tr').should('have.length', 0)
  })

  it('renders row drag handles', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a']], config: {} },
    })
    cy.get('.row-handle').should('have.length', 1)
  })

  it('renders column drag handles', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b']], config: {} },
    })
    cy.get('.col-handle').should('have.length', 2)
  })

  it('emits update:modelValue when typing in a cell', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(TableField, {
      props: { modelValue: [['a']], config: {}, 'onUpdate:modelValue': onUpdate },
    })
    cy.get('tbody textarea').first().type('x')
    cy.get('@update').should('have.been.calledWith', [['ax']])
  })

  it('renders one row component per row', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b'], ['c', 'd'], ['e', 'f']], config: {} },
    }).then(({ wrapper }) => {
      const rows = wrapper.findAllComponents(TableRow)

      expect(rows).to.have.length(3)
      expect(rows.map((row) => row.props('rowidx'))).to.deep.equal([0, 1, 2])
      expect(rows[1].props('row')).to.deep.equal(['c', 'd'])
    })
    cy.get('tbody tr').eq(2).find('textarea:not(.v-textarea__sizer)').last().should('have.value', 'f')
  })

  it('renders only the row of the changed cell', () => {
    // counts the updates of each row component, global mixins are only passed by plugins
    const counts = [0, 0, 0]
    const counter = {
      install: (app) => app.mixin({
        updated() {
          if (this.$.type === TableRow) counts[this.rowidx]++
        }
      })
    }
    // the host passes the value reactively like the parent passing back the emitted value
    const state = reactive({ value: [['a'], ['b'], ['c']] })
    const Host = {
      render: () => h(TableField, { modelValue: state.value, config: {}, 'onUpdate:modelValue': (val) => { state.value = val } })
    }
    let before

    cy.mount(Host, { global: { plugins: [counter] } })
    cy.get('tbody textarea:not(.v-textarea__sizer)').eq(2).should('have.value', 'c').then(() => {
      before = [...counts]
    })
    cy.get('tbody textarea:not(.v-textarea__sizer)').eq(1).type('xy')
    cy.wrap(state).its('value').should('deep.equal', [['a'], ['bxy'], ['c']]).then(() => {
      expect(counts[0]).to.equal(before[0])
      expect(counts[1]).to.be.greaterThan(before[1])
      expect(counts[2]).to.equal(before[2])
    })
  })

  it('renders row action menus when not readonly', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a'], ['b']], config: {} },
    })
    // Each row has an action button (mdi-dots-vertical)
    cy.get('tbody .btn-actions button').should('have.length', 2)
  })

  it('hides row action menus in readonly mode', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a']], config: {}, readonly: true },
    })
    cy.get('tbody .btn-actions button').should('not.exist')
  })

  it('renders column action menus when not readonly', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b']], config: {} },
    })
    cy.get('thead .btn-actions button').should('have.length', 2)
  })

  it('runs the row and column actions and hides remove for the last row and column', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(TableField, {
      props: { modelValue: [['a']], config: {}, 'onUpdate:modelValue': onUpdate },
    })

    cy.get('tbody .btn-actions button').click()
    cy.contains('.v-overlay--active .v-toolbar-title', 'Row actions').should('exist')
    cy.get('.v-overlay--active .action-remove').should('not.exist')
    cy.get('.v-overlay--active .action-insert-after').click()
    cy.get('tbody tr').should('have.length', 2)

    cy.get('thead .btn-actions button').click()
    cy.contains('.v-overlay--active .v-toolbar-title', 'Column actions').should('exist')
    cy.get('.v-overlay--active .action-remove').should('not.exist')
    cy.get('.v-overlay--active .action-insert-before').click()
    cy.get('.col-handle').should('have.length', 2)

    cy.get('tbody tr').eq(1).find('.btn-actions button').click()
    cy.get('.v-overlay--active .action-remove').click()
    cy.get('tbody tr').should('have.length', 1)
  })

  it('hides column action menus in readonly mode', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b']], config: {}, readonly: true },
    })
    cy.get('thead .btn-actions button').should('not.exist')
  })

  it('validates immediately on load', () => {
    const onError = cy.spy().as('error')
    cy.mount(TableField, { props: { modelValue: [['a']], config: { min: 2 }, onError } })
    cy.get('@error').should('have.been.calledWith', true)
  })

  it('hides the drag handles and makes the cells readonly in readonly mode', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b']], config: {}, readonly: true },
    })
    cy.get('.row-handle').should('not.exist')
    cy.get('.col-handle').should('not.exist')
    cy.get('tbody textarea:not(.v-textarea__sizer)').each(($el) => {
      cy.wrap($el).should('have.attr', 'readonly')
    })
  })

  it('removes the selected column and keeps the IDs of the others', () => {
    const onUpdate = cy.spy().as('update')

    cy.mount(TableField, {
      props: { modelValue: [['a', 'b', 'c'], ['d', 'e', 'f']], config: {}, 'onUpdate:modelValue': onUpdate },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm
      const [first, , third] = vm.cols

      vm.rmCol(1)

      expect(vm.cols).to.deep.equal([first, third])
      expect(vm.columns[0]).to.equal(null)
      expect(vm.columns[vm.columns.length - 1]).to.equal(null)
    })
    cy.get('@update').should('have.been.calledWith', [['a', 'c'], ['d', 'f']])
  })

  it('inserts columns with new IDs without changing the existing ones', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b']], config: {} },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm
      const [first, second] = vm.cols

      vm.addCol(1)

      expect(vm.cols).to.have.length(3)
      expect(vm.cols[0]).to.equal(first)
      expect(vm.cols[2]).to.equal(second)
      expect(new Set(vm.cols).size).to.equal(3)
      expect(vm.table).to.deep.equal([['a', '', 'b']])
    })
  })

  it('keeps the row keys when rows are moved', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a'], ['b']], config: {} },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm
      const keys = vm.table.map((row) => vm.rowKey(row))

      vm.table.reverse()

      expect(vm.table.map((row) => vm.rowKey(row))).to.deep.equal([...keys].reverse())
      expect(keys[0]).not.to.equal(keys[1])
    })
  })

  it('keeps the placeholders at both ends when a column is dropped outside of them', () => {
    const onUpdate = cy.spy().as('update')

    cy.mount(TableField, {
      props: { modelValue: [['a', 'b', 'c']], config: {}, 'onUpdate:modelValue': onUpdate },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm
      const [first, second, third] = vm.cols

      // the sortable list has already moved the last column before the first placeholder
      vm.columns.splice(0, 0, vm.columns.splice(3, 1)[0])
      vm.move({ oldIndex: 3, newIndex: 0 })

      expect(vm.columns).to.deep.equal([null, third, first, second, null])
      expect(vm.table).to.deep.equal([['c', 'a', 'b']])

      // and the first column after the last placeholder
      vm.columns.push(vm.columns.splice(1, 1)[0])
      vm.move({ oldIndex: 1, newIndex: 4 })

      expect(vm.columns).to.deep.equal([null, first, second, third, null])
      expect(vm.table).to.deep.equal([['a', 'b', 'c']])
    })
  })

  it('prevents dropping columns onto the placeholder columns', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b']], config: {} },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm
      const cells = wrapper.element.querySelectorAll('.col-header > td')

      expect(vm.movable({ related: cells[0] })).to.equal(false)
      expect(vm.movable({ related: cells[1] })).to.equal(true)
      expect(vm.movable({ related: cells[cells.length - 1] })).to.equal(false)
    })
  })

  it('labels the cells by row and column', () => {
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b'], ['c', 'd']], config: {} },
    })
    cy.get('tbody textarea:not(.v-textarea__sizer)').eq(3).should('have.attr', 'aria-label', 'Row 2, column 2')
  })

  it('moves rows with Alt and the arrow keys', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(TableField, {
      props: { modelValue: [['a'], ['b']], config: {}, 'onUpdate:modelValue': onUpdate },
    })

    cy.get('.row-handle').first().focus().trigger('keydown', { key: 'ArrowDown', altKey: true })
    cy.get('@update').should('have.been.calledOnceWith', [['b'], ['a']])
    cy.get('.row-handle').last().should('have.focus')

    cy.get('.row-handle').last().trigger('keydown', { key: 'ArrowDown', altKey: true })
    cy.get('.row-handle').last().trigger('keydown', { key: 'ArrowUp' })
    cy.get('@update').should('have.been.calledOnce')
  })

  it('moves columns with Alt and the arrow keys', () => {
    const onUpdate = cy.spy().as('update')
    cy.mount(TableField, {
      props: { modelValue: [['a', 'b'], ['c', 'd']], config: {}, 'onUpdate:modelValue': onUpdate },
    })

    cy.get('.col-handle').last().focus().trigger('keydown', { key: 'ArrowLeft', altKey: true })
    cy.get('@update').should('have.been.calledOnceWith', [['b', 'a'], ['d', 'c']])
    cy.get('.col-handle').first().should('have.focus')
    cy.get('tbody textarea').first().should('have.value', 'b')

    cy.get('.col-handle').first().trigger('keydown', { key: 'ArrowLeft', altKey: true })
    cy.get('@update').should('have.been.calledOnce')
  })

  it('keeps the columns and action items when a changed cell value is passed back', () => {
    // the host passes the value reactively like the parent passing back the emitted value
    const state = reactive({ value: [['a', 'b'], ['c', 'd']] })
    const Host = {
      render: () => h(TableField, { modelValue: state.value, config: {}, 'onUpdate:modelValue': (val) => { state.value = val } })
    }

    cy.mount(Host).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm.$.proxy
      const columns = [...vm.columns]
      const cols = vm.cols
      const items = wrapper.findAllComponents(ListActions).map((c) => c.props('item'))

      vm.table[0][1] = 'x'
      vm.update()

      return nextTick().then(() => {
        expect(state.value).to.deep.equal([['a', 'x'], ['c', 'd']])
        expect(vm.columns).to.deep.equal(columns)
        // the computed columns aren't re-evaluated if the column IDs are unchanged
        expect(vm.cols).to.equal(cols)
        wrapper.findAllComponents(ListActions).forEach((c, idx) => expect(c.props('item')).to.equal(items[idx]))
      })
    })
  })

  it('updates the columns if the passed value has a different column count', () => {
    const state = reactive({ value: [['a', 'b']] })
    const Host = { render: () => h(TableField, { modelValue: state.value, config: {} }) }

    cy.mount(Host).then(({ wrapper }) => {
      const vm = wrapper.findComponent(TableField).vm.$.proxy
      const [first, second] = vm.cols

      state.value = [['a', 'b', 'c']]

      return nextTick().then(() => {
        expect(vm.cols).to.have.length(3)
        expect(vm.cols.slice(0, 2)).to.deep.equal([first, second])
        expect(vm.columns[0]).to.equal(null)
        expect(vm.columns[vm.columns.length - 1]).to.equal(null)
      })
    })
    cy.get('.col-handle').should('have.length', 3)
  })
})
