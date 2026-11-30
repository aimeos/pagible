import { contentMarkdown, fromMarkdown, toMarkdown } from '../../../js/contentmarkdown'

describe('contentmarkdown', () => {
  it('converts text, code and heading elements to Markdown', () => {
    expect(toMarkdown({ type: 'text', data: { text: 'Hello' } })).to.equal('Hello')
    expect(toMarkdown({ type: 'code', data: { lang: 'js', text: 'x()' } })).to.equal('```js\nx()\n```')
    expect(toMarkdown({ type: 'code', data: { lang: 'md', text: '````\n```' } })).to.equal('`````md\n````\n```\n`````')
    expect(toMarkdown({ type: 'heading', data: { level: '2', title: 'Title' } })).to.equal('## Title')
    expect(toMarkdown({ type: 'image', data: {} })).to.equal('')
  })

  it('splits Markdown into element types and data', () => {
    return fromMarkdown('## Title\n\nSome *text*\n\n```js\nx()\n```').then((list) => {
      expect(list).to.deep.equal([
        { type: 'heading', data: { title: 'Title', level: '2' } },
        { type: 'text', data: { text: 'Some *text*' } },
        { type: 'code', data: { lang: 'js', text: 'x()' } }
      ])
    })
  })

  it('keeps the Markdown source of other blocks', () => {
    return fromMarkdown('- [ ] todo\n\nnote[^1]\n\n[^1]: Footnote').then((list) => {
      expect(list.map((el) => el.data.text)).to.deep.equal(['- [ ] todo', 'note[^1]', '[^1]: Footnote'])
    })
  })
})

describe('contentMarkdown', () => {
  function markdown(content, selected = content, canSave = true) {
    const vm = {
      canSave,
      content,
      section: 'main',
      $emit: cy.stub(),
      $gettext: (msg) => msg,
      messages: { add: cy.stub(), denied: cy.stub(), error: cy.stub() },
      entry: (type, props) => ({ id: 'new', group: 'main', type, ...props }),
      selection: () => selected,
      without: (items) => content.filter((el) => !items.includes(el))
    }

    for (const [name, fn] of Object.entries(contentMarkdown.methods)) {
      vm[name] = fn.bind(vm)
    }

    return vm
  }

  it('does not merge or split without page:save permission', () => {
    const vm = markdown([{ type: 'text', data: { text: 'a' } }, { type: 'text', data: { text: 'b' } }], undefined, false)

    vm.merge()

    return vm.split(0).then(() => {
      expect(vm.messages.denied).to.have.been.calledTwice
      expect(vm.$emit).not.to.have.been.called
    })
  })

  it('merges only at least two elements', () => {
    const vm = markdown([{ type: 'text', data: { text: 'a' } }, { type: 'image', data: {} }])

    vm.merge()
    expect(vm.messages.add).to.have.been.calledOnceWith('Select at least two text, code or heading elements', 'info')
    expect(vm.$emit).not.to.have.been.called
  })

  it('merges the elements without a trailing blank line', () => {
    const content = [{ type: 'heading', data: { level: '1', title: 'Title' } }, { type: 'text', data: { text: 'Text' } }]
    const vm = markdown(content)

    vm.merge()
    expect(vm.$emit.firstCall.args[1][0].data.text).to.equal('# Title\n\nText')
  })

  it('does not replace an element edited while splitting', () => {
    const vm = markdown([{ id: 'a', type: 'text', data: { text: '# Title\n\nText' } }])
    const promise = vm.split(0)

    vm.content = [{ id: 'a', type: 'text', data: { text: 'mine' } }]

    return promise.then(() => {
      expect(vm.$emit).not.to.have.been.called
      expect(vm.messages.add).to.have.been.calledOnceWith('The element was changed while splitting, please split it again', 'info')
    })
  })

  it('marks the split elements as changed', () => {
    const vm = markdown([{ id: 'a', type: 'text', data: { text: '# Title\n\nText' } }])

    return vm.split(0).then(() => {
      expect(vm.$emit.firstCall.args[1].map((el) => el._changed)).to.deep.equal([true, true])
    })
  })

  it('keeps an empty text element when splitting', () => {
    const vm = markdown([{ id: 'a', type: 'text', data: { text: '' } }])

    return vm.split(0).then(() => {
      expect(vm.$emit).not.to.have.been.called
      expect(vm.messages.add).to.have.been.calledOnceWith('Not available for this content element', 'error')
    })
  })
})
