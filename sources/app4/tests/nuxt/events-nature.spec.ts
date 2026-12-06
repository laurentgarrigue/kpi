// Component test (project `nuxt`): nature d'un événement, colonne et sélecteur (FEATURE_EVENT_NATURE.md NAT-07).
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import NatureCell from '../../components/events/NatureCell.vue'
import NatureSelect from '../../components/events/NatureSelect.vue'
import { t } from './helpers'

const options = [{ code: 'FINAL_SINGLE', label: 'Championship final' }, { code: 'DAY_MULTI', label: 'Multiple national gameday' }]

describe('NatureCell (NAT-07)', () => {
  it('shows a proposed nature in italics with the « proposed » mention', async () => {
    const wrapper = await mountSuspended(NatureCell, { props: { event: { nature: null, proposedNature: 'DAY_MULTI', effectiveNature: 'DAY_MULTI' }, options } })
    const proposed = wrapper.find('[data-testid="event-nature-proposed"]')
    expect(proposed.classes()).toContain('italic')
    expect(proposed.text()).toContain('Multiple national gameday')
    expect(proposed.text()).toContain(t('events.nature.proposed'))
  })

  it('shows a confirmed nature plainly', async () => {
    const wrapper = await mountSuspended(NatureCell, { props: { event: { nature: 'FINAL_SINGLE', proposedNature: 'DAY_MULTI', effectiveNature: 'FINAL_SINGLE' }, options } })
    expect(wrapper.find('[data-testid="event-nature-confirmed"]').text()).toBe('Championship final')
    expect(wrapper.find('[data-testid="event-nature-proposed"]').exists()).toBe(false)
  })
})

describe('NatureSelect (NAT-07)', () => {
  it('offers « not confirmed » with the proposal, then the catalogue, and emits the chosen code', async () => {
    const wrapper = await mountSuspended(NatureSelect, { props: { modelValue: '', options, proposed: 'DAY_MULTI' } })
    const labels = wrapper.findAll('option').map(option => option.text())
    expect(labels).toEqual([t('events.nature.unconfirmed_with_proposal', { nature: 'Multiple national gameday' }), 'Championship final', 'Multiple national gameday'])

    await wrapper.find('[data-testid="event-nature-select"]').setValue('FINAL_SINGLE')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['FINAL_SINGLE'])
  })

  it('says « not confirmed » alone when there is no proposal', async () => {
    const wrapper = await mountSuspended(NatureSelect, { props: { modelValue: '', options, proposed: null } })
    expect(wrapper.findAll('option')[0]!.text()).toBe(t('events.nature.unconfirmed'))
  })
})
