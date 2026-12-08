import { blank, statusColor, statusText, toForm, toInput, triggerText, validSchedule } from '../../../src/agents'

const $pgettext = (context, value) => value

describe('agents', () => {
  it('converts agents to form values and back', () => {
    const item = {
      name: 'SEO', prompt: 'Check', instructions: null, status: true, publish: false,
      schedule: null, events: ['published'], parent_id: null
    }
    const form = toForm(item)

    expect(form).to.deep.equal({ ...blank(), name: 'SEO', prompt: 'Check', status: true, events: ['published'] })
    expect(form.events).not.to.equal(item.events)

    expect(toInput({ ...form, name: ' SEO ', schedule: ' 0 6 * * 1 ', parentId: ' p1 ' })).to.deep.equal({
      name: 'SEO', prompt: 'Check', instructions: '', status: true, publish: false,
      schedule: '0 6 * * 1', events: ['published'], parent_id: 'p1'
    })
    expect(toInput(blank())).to.include({ schedule: null, parent_id: null })
    // the hidden page isn't saved without events
    expect(toInput({ ...form, events: [], parentId: 'p1' })).to.include({ parent_id: null })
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
})
