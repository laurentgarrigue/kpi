import { describe, expect, it } from 'vitest'
import { requiresSurclassement } from '../../utils/surclassement'

describe('competitions requiring an age overclassing', () => {
  it('covers the 2027 competitions, CF Mixte (ex-CFH) and N2 Dames', () => {
    for (const code of ['CFM', 'CFH', 'N2D']) expect(requiresSurclassement(code, 'CAD'), code).toBe(true)
  })

  it('never applies to an exempt category nor to an unlisted competition', () => {
    expect(requiresSurclassement('CFM', 'SEN')).toBe(false)
    expect(requiresSurclassement('NPO', 'CAD')).toBe(false)
  })
})
