import App from '../../js/App.vue'
import { isReactive } from 'vue'
import { localeItems, txLocaleItems } from '../../js/options'
import { url } from '../../js/urls'
import { toBlob } from '../../js/files'
import { slugify, debounce } from '../../js/utils'
import { write, translate, transcribe } from '../../js/ai'
import { CHANGED, emit } from '../../js/echo'
import { apolloClient } from '../../js/graphql'
import { useUserStore, useMessageStore, useViewStack } from '../../js/stores'

describe('App', () => {
  it('renders v-application', () => {
    cy.mount(App, {
      global: {
        mocks: { $route: { path: '/' } },
      },
    })
    cy.get('.v-application').should('exist')
  })

  it('restores the stored theme when the user is loaded', () => {
    cy.mount(App, {
      global: {
        mocks: { $route: { path: '/' } },
      },
    }).then(({ wrapper }) => {
      const vm = wrapper.findComponent(App).vm

      useUserStore().me = { permission: {}, settings: { app: { theme: 'dark' } } }

      return vm.$nextTick().then(() => {
        expect(vm.theme.global.name.value).to.equal('dark')
      })
    })
  })

  it('evicts the cached lists on changes made in this tab too', () => {
    const evict = cy.stub(apolloClient.cache, 'evict')

    cy.mount(App, {
      global: {
        mocks: { $route: { path: '/' } },
      },
    }).then(() => {
      emit('page', CHANGED, { id: 'page-1' })
      emit('file', 'saved', { id: 'file-1' })

      expect(evict).to.have.been.calledWith({ id: 'ROOT_QUERY', fieldName: 'pages' })
      expect(evict).to.have.been.calledWith({ id: 'ROOT_QUERY', fieldName: 'files' })
    })
  })
})

describe('slugify()', () => {
  it('converts spaces to hyphens and lowercases', () => {
    expect(slugify('Hello World')).to.equal('hello-world')
  })

  it('replaces special characters with hyphens', () => {
    expect(slugify('Foo & Bar')).to.equal('foo-bar')
    expect(slugify('a@b#c')).to.equal('a-b-c')
  })

  it('collapses consecutive hyphens', () => {
    expect(slugify('a  &  b')).to.equal('a-b')
  })

  it('trims leading and trailing hyphens', () => {
    expect(slugify(' Hello ')).to.equal('hello')
  })

  it('returns empty string for falsy input', () => {
    expect(slugify('')).to.equal('')
    expect(slugify(null)).to.equal('')
    expect(slugify(undefined)).to.equal('')
  })
})

describe('url()', () => {
  it('returns empty string for falsy path', () => {
    expect(url('')).to.equal('')
    expect(url(null)).to.equal('')
  })

  it('returns non-string values as-is', () => {
    const obj = { key: 'val' }
    expect(url(obj)).to.equal(obj)
  })

  it('returns absolute http URLs unchanged', () => {
    expect(url('http://example.com/img.jpg')).to.equal('http://example.com/img.jpg')
    expect(url('https://cdn.example.com/a.png')).to.equal('https://cdn.example.com/a.png')
  })

  it('returns blob URLs unchanged', () => {
    expect(url('blob:http://localhost/abc')).to.equal('blob:http://localhost/abc')
  })

  it('prepends the storage URL for relative paths', () => {
    expect(url('images/photo.jpg')).to.equal('/storage/images/photo.jpg')
  })

  it('proxies http URLs when proxy flag is true', () => {
    const result = url('http://example.com/img.jpg', true)
    expect(result).to.include(encodeURIComponent('http://example.com/img.jpg'))
  })

  it('does not proxy relative paths even when proxy is true', () => {
    expect(url('images/photo.jpg', true)).to.equal('/storage/images/photo.jpg')
  })
})

describe('toBlob()', () => {
  it('returns null for falsy input', () => {
    expect(toBlob('')).to.be.null
    expect(toBlob(null)).to.be.null
  })

  it('returns a Blob with default image/png type', () => {
    const blob = toBlob('AAAA')
    expect(blob).to.be.instanceOf(Blob)
    expect(blob.type).to.equal('image/png')
  })

  it('accepts a custom mime type', () => {
    const blob = toBlob('AAAA', 'image/jpeg')
    expect(blob.type).to.equal('image/jpeg')
  })
})

describe('debounce()', () => {
  it('returns a function', () => {
    expect(debounce(() => {}, 100)).to.be.a('function')
  })

  it('delays execution by the specified delay', () => {
    let called = false
    const debounced = debounce(() => { called = true }, 50)
    debounced()
    expect(called).to.be.false
  })
})

describe('viewStack', () => {
  it('pushes a view onto the stack', () => {
    const viewStack = useViewStack()
    const before = viewStack.stack.length
    viewStack.openView({ render() { return 'test' } })
    expect(viewStack.stack).to.have.length(before + 1)
  })

  it('does nothing when component is falsy', () => {
    const viewStack = useViewStack()
    const before = viewStack.stack.length
    viewStack.openView(null)
    expect(viewStack.stack).to.have.length(before)
  })

  it('passes the props to stacked views unchanged', () => {
    const viewStack = useViewStack()
    const initial = { id: 'page-1', content: [] }

    viewStack.openView({ render() { return 'test' } }, { initial, stacked: true })

    expect(viewStack.stack[0].props.initial).to.equal(initial)
    expect(isReactive(viewStack.stack[0].props.initial)).to.be.false
  })

  it('closeView() pops the last view', () => {
    const viewStack = useViewStack()
    viewStack.openView({ render() { return 'a' } })
    viewStack.openView({ render() { return 'b' } })
    const len = viewStack.stack.length
    viewStack.closeView()
    expect(viewStack.stack).to.have.length(len - 1)
  })
})

describe('localeItems()', () => {
  it('returns an array of locale entries', () => {
    const list = localeItems()
    expect(list).to.be.an('array')
    expect(list.length).to.be.greaterThan(0)
    expect(list[0]).to.have.property('value')
    expect(list[0]).to.have.property('title')
  })

  it('prepends a None entry when none=true', () => {
    const list = localeItems(true)
    expect(list[0].value).to.be.null
    expect(list[0].title).to.be.a('string')
  })
})

describe('txLocaleItems()', () => {
  it('returns an array', () => {
    expect(txLocaleItems()).to.be.an('array')
  })

  it('excludes the current locale', () => {
    const list = txLocaleItems('en')
    expect(list.every(item => item.code !== 'en')).to.be.true
  })
})

describe('write()', () => {
  it('denies without text:write permission', () => {
    const user = useUserStore()
    user.me = { permission: {} }
    write('prompt')
    const msgs = useMessageStore()
    expect(msgs.queue.some(m => m.color === 'error')).to.be.true
  })

  it('returns empty for blank prompt with permission', () => {
    const user = useUserStore()
    user.me = { permission: { 'text:write': true } }
    write('  ').then(result => {
      expect(result).to.equal('')
    })
  })
})

describe('translate()', () => {
  it('denies without text:translate permission', () => {
    const user = useUserStore()
    user.me = { permission: {} }
    translate(['hello'], 'de')
    const msgs = useMessageStore()
    expect(msgs.queue.some(m => m.color === 'error')).to.be.true
  })

  it('resolves empty array for empty texts', () => {
    const user = useUserStore()
    user.me = { permission: { 'text:translate': true } }
    translate([], 'de').then(result => {
      expect(result).to.deep.equal([])
    })
  })

  it('shows an error and resolves null when target language is missing', () => {
    const user = useUserStore()
    user.me = { permission: { 'text:translate': true } }
    return translate(['hello'], '').then(result => {
      expect(result).to.be.null
      expect(useMessageStore().queue.some(m => m.color === 'error' && m.text.includes('Target language is required'))).to.be.true
    })
  })
})

describe('transcribe()', () => {
  it('denies without audio:transcribe permission', () => {
    const user = useUserStore()
    user.me = { permission: {} }
    transcribe('audio.mp3')
    const msgs = useMessageStore()
    expect(msgs.queue.some(m => m.color === 'error')).to.be.true
  })
})
