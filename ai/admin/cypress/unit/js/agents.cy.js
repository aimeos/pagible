import { actionText, blank, draftLists, itemRoute, itemTypeText, statusColor, statusText, toForm, toInput, triggerText, validSchedule } from '../../../src/agents'

const $pgettext = (context, value) => value

describe('agents', () => {
  it('converts agents to form values and back', () => {
    const item = {
      name: 'SEO', prompt: 'Check', status: true,
      schedule: null, events: ['published']
    }
    const form = toForm(item)

    expect(form).to.deep.equal({ ...blank(), name: 'SEO', prompt: 'Check', status: true, events: ['published'] })
    expect(form.events).not.to.equal(item.events)

    expect(toInput({ ...form, name: ' SEO ', schedule: ' 0 6 * * 1 ' })).to.deep.equal({
      name: 'SEO', prompt: 'Check', status: true,
      schedule: '0 6 * * 1', events: ['published']
    })
    expect(toInput(blank())).to.include({ schedule: null })
    expect(toInput({ ...form, schedule: null })).to.include({ schedule: null })
  })

  it('validates schedules', () => {
    expect(validSchedule('')).to.equal(true)
    expect(validSchedule(null)).to.equal(true)
    expect(validSchedule('0 6 * * 1')).to.equal(true)
    expect(validSchedule('@daily')).to.equal(true)
    expect(validSchedule('0 6 * *')).to.equal(false)
    expect(validSchedule('@sometimes')).to.equal(false)
  })

  it('returns the texts and colors of runs', () => {
    expect(statusText($pgettext, 'failed')).to.equal('Failed')
    expect(statusText($pgettext, 'other')).to.equal('other')
    expect(triggerText($pgettext, 'manual')).to.equal('Started manually')
    expect(triggerText($pgettext, null)).to.equal('')
    expect(statusColor('done')).to.equal('success')
    expect(statusColor('other')).to.equal(undefined)
  })

  it('returns the lists with the drafts of agents', () => {
    expect(draftLists($pgettext).map((list) => list.type)).to.deep.equal(['page', 'element', 'file'])
    expect(draftLists($pgettext)[0]).to.deep.equal({ type: 'page', path: '/pages', text: 'Pages' })
  })

  it('describes and links the changed items', () => {
    expect(itemTypeText($pgettext, 'element')).to.equal('Element')
    expect(itemTypeText($pgettext, 'other')).to.equal('other')
    expect(actionText($pgettext, 'dropped')).to.equal('deleted')
    expect(actionText($pgettext, 'other')).to.equal('other')

    expect(itemRoute({ type: 'page', id: 'p1' })).to.equal('/pages/p1')
    expect(itemRoute({ type: 'file', id: 'f1' })).to.equal('/files/f1')
    expect(itemRoute({ type: 'other', id: 'o1' })).to.equal(null)
    expect(itemRoute({ type: 'element' })).to.equal(null)
  })
})
