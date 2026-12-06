// PAGE_CMS.md ADM-CMS-32, PAGE_CONTENT.md CNT-11 — icon of the type of a document before its link, same in app3 and app4.
import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const read = (path: string) => readFileSync(new URL(path, import.meta.url), 'utf8')
const css = read('../app/assets/css/document-links.css')
const FAMILIES = {
  pdf: ['pdf'],
  text: ['doc', 'docx', 'odt'],
  sheet: ['xls', 'xlsx', 'ods', 'csv'],
  slides: ['ppt', 'pptx', 'odp'],
} as const
const EXTENSIONS = Object.values(FAMILIES).flat()

/** Selectors of the rule that holds this declaration (the rule body follows its selector list). */
const selectorsOf = (declaration: string) => [...css.matchAll(/([^{}]+)\{([^}]*)\}/g)]
  .filter(([, , body]) => body!.includes(declaration))
  .map(([, selectors]) => selectors!)
  .join(',')

describe('document links (ADM-CMS-32, CNT-11)', () => {
  it.each(EXTENSIONS)('CNT-11: a link to a .%s file shows its extension, with or without a query', (extension) => {
    const rule = selectorsOf(`content: "${extension}";`)
    expect(rule).toContain(`a[href$=".${extension}" i]`)
    expect(rule).toContain(`a[href*=".${extension}?" i]`)
  })

  it.each(Object.entries(FAMILIES))('CNT-11: the %s family has its colour, for links and app4 badges', (family, extensions) => {
    const rule = [...css.matchAll(new RegExp(`(\\.kpi-doc-badge--${family},[^{]+)\\{\\s*background-color`, 'g'))].map(match => match[1]).join('')
    expect(rule, family).not.toBe('')
    for (const extension of extensions) expect(rule).toContain(`a[href$=".${extension}" i]`)
  })

  it('ADM-CMS-32: no « (PDF) » is written after a link any more', () => {
    expect(read('../../app3/app/assets/css/main.css')).not.toContain('(PDF)')
  })

  it('ADM-CMS-32: app4 ships the same icons as the public site', () => {
    expect(read('../../app4/assets/css/document-links.css')).toBe(css)
  })
})
