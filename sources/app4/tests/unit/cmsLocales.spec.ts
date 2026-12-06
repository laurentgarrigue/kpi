// The labels of the categories screen (ADM-CMS-33) live under `cms.category_admin`: `cms.categories` stays the plain
// « Catégories » used by the article editor and the article list.
import { describe, expect, it } from 'vitest'
import fr from '../../i18n/locales/fr.json'
import en from '../../i18n/locales/en.json'

describe('editorial locales', () => {
  it('keep cms.categories a text, next to the labels of the categories screen', () => {
    expect(fr.cms.categories).toBe('Catégories')
    expect(en.cms.categories).toBe('Categories')
    expect(Object.keys(fr.cms.category_admin)).toEqual(Object.keys(en.cms.category_admin))
  })
})
