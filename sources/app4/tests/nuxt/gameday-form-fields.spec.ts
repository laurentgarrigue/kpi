// Component tests (project `nuxt`): cadre vert « Calendrier public » d'une journée et select de compétitions restreint.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import GamedayCalendarFields from '../../components/admin/GamedayCalendarFields.vue'
import CompetitionGroupedSelect from '../../components/admin/CompetitionGroupedSelect.vue'
import type { GamedayCalendarFields as Fields } from '../../types/gamedays'
import { t } from './helpers'

const fields = (): Fields => ({ nom: 'Journée 1', dateDebut: '2027-01-16', dateFin: '2027-01-17', lieu: 'Cachan', departement: '94', planEau: 'Piscine' })

describe('GamedayCalendarFields', () => {
  it('shows the public calendar fields: name, then dates, place, department, water body', async () => {
    const wrapper = await mountSuspended(GamedayCalendarFields, { props: { modelValue: fields() } })
    expect(wrapper.find('h3').text()).toBe(t('gamedays.calendar_public'))
    const values = wrapper.findAll('input').map(input => (input.element as HTMLInputElement).value)
    expect(values).toEqual(['Journée 1', '2027-01-16', '2027-01-17', expect.any(String), '94', 'Piscine'])
    expect(wrapper.findAll('input[type="date"]')).toHaveLength(2)
  })

  it('writes the edited values back to the model', async () => {
    const model = fields()
    const wrapper = await mountSuspended(GamedayCalendarFields, { props: { modelValue: model } })
    const [nom, debut, fin] = wrapper.findAll('input')
    await nom!.setValue('Coupe')
    await debut!.setValue('2027-02-01')
    await fin!.setValue('2027-02-02')
    expect(model).toMatchObject({ nom: 'Coupe', dateDebut: '2027-02-01', dateFin: '2027-02-02' })
  })

  it('fills the department when a city is picked, and the place when it is typed', async () => {
    const model = { ...fields(), departement: '' }
    const wrapper = await mountSuspended(GamedayCalendarFields, { props: { modelValue: model } })
    const city = wrapper.findComponent({ name: 'AdminTextAutocomplete' })
    city.vm.$emit('update:modelValue', 'Cachan')
    city.vm.$emit('select', { label: 'Cachan', departement: '94' })
    expect(model).toMatchObject({ lieu: 'Cachan', departement: '94' })
    city.vm.$emit('select', { label: 'Ailleurs' })
    expect(model.departement).toBe('94')
  })
})

describe('CompetitionGroupedSelect', () => {
  it('lists only the given competition codes', async () => {
    const workContext = useWorkContextStore()
    workContext.competitions = [
      { code: 'N1H', libelle: 'National 1 Hommes', soustitre: null, soustitre2: null, titreActif: true, enActif: true, codeTypeclt: 'CHPT', codeRef: 'N1H', groupeLibelle: null },
      { code: 'N1D', libelle: 'National 1 Dames', soustitre: null, soustitre2: null, titreActif: true, enActif: true, codeTypeclt: 'CHPT', codeRef: 'N1D', groupeLibelle: null },
    ]
    const all = await mountSuspended(CompetitionGroupedSelect, { props: { modelValue: 'N1H', showNationalOption: false } })
    expect(all.findAll('option')).toHaveLength(2)
    const some = await mountSuspended(CompetitionGroupedSelect, { props: { modelValue: 'N1D', showNationalOption: false, codes: ['N1D'] } })
    expect(some.findAll('option').map(option => option.attributes('value'))).toEqual(['N1D'])
  })
})
