import { describe, expect, it } from 'vitest'
import { canGetAdminPdf, INSTANCES_JURY_SIZE, instancesJuryQuery, legacyAdminPdf, migratedLegacyPdf, publicPdfHref, publicPdfUrl } from '../../utils/pdf'

const LEGACY = 'https://kpi.localhost'

describe('canGetAdminPdf (PDF_GOTENBERG.md § 7, PDF-FRONT-04)', () => {
  it('follows the minimum role of each document', () => {
    expect(canGetAdminPdf(8, 'teams-groups')).toBe(true)
    expect(canGetAdminPdf(9, 'teams-groups')).toBe(false)
    expect(canGetAdminPdf(9, 'scoresheet')).toBe(true) // I4: the scorer prints the scoresheets
    expect(canGetAdminPdf(6, 'ranking')).toBe(true)
    expect(canGetAdminPdf(7, 'ranking')).toBe(false) // I5: computed ranking for profiles 1–6
    expect(canGetAdminPdf(3, 'referees-pool')).toBe(false)
    expect(canGetAdminPdf(1, 'club-ranking')).toBe(true) // PAGE_CLASSEMENT_NATIONAL_CLUBS.md Q-1: profile 1 only
    expect(canGetAdminPdf(2, 'club-ranking')).toBe(false)
    expect(canGetAdminPdf(1, 'rules-catalog')).toBe(true) // FEATURE_RULES_CATALOG_PDF.md RCAT-12
    expect(canGetAdminPdf(2, 'rules-catalog')).toBe(false)
    expect(canGetAdminPdf(10, 'rules-catalog')).toBe(false)
  })

  it('gives the profile 10 the presence and control sheets only (I1)', () => {
    expect(canGetAdminPdf(10, 'presence')).toBe(true)
    expect(canGetAdminPdf(10, 'scrutineering-control')).toBe(true)
    expect(canGetAdminPdf(10, 'teams-groups')).toBe(false)
    expect(canGetAdminPdf(10, 'presence', 'visa')).toBe(false)
    expect(canGetAdminPdf(3, 'scrutineering-control')).toBe(false)
    // le profil 5 (représentant CNA, juge arbitre) imprime la feuille de contrôle, pas le profil 6
    expect(canGetAdminPdf(5, 'scrutineering-control')).toBe(true)
    expect(canGetAdminPdf(6, 'scrutineering-control')).toBe(false)
  })

  it('checks the options adding data (I2)', () => {
    expect(canGetAdminPdf(6, 'presence', 'visa')).toBe(true)
    expect(canGetAdminPdf(7, 'presence', 'visa')).toBe(false)
    expect(canGetAdminPdf(3, 'presence', 'birthdate')).toBe(false)
    expect(canGetAdminPdf(2, 'presence', 'birthdate')).toBe(true)
  })
})

describe('legacyAdminPdf (phase 0)', () => {
  it('recognises an admin PDF page with its query', () => {
    expect(legacyAdminPdf(`${LEGACY}/admin/FeuillePresence.php?team=12&compet=N1H`, LEGACY))
      .toEqual({ page: 'FeuillePresence.php', query: { team: '12', compet: 'N1H' } })
  })

  it('ignores public PDFs, online scoresheets and other sites', () => {
    expect(legacyAdminPdf(`${LEGACY}/PdfCltChpt.php?S=2026`, LEGACY)).toBeNull()
    expect(legacyAdminPdf(`${LEGACY}/admin/FeuilleMarque2.php?idMatch=1`, LEGACY)).toBeNull()
    expect(legacyAdminPdf('https://evil.example/admin/FeuillePresence.php', LEGACY)).toBeNull()
    expect(legacyAdminPdf('not a url', LEGACY)).toBeNull()
  })
})

describe('publicPdfUrl', () => {
  it('builds the api2 public route', () => {
    expect(publicPdfUrl('https://kpi.localhost/api2', 'ranking', { season: 2026, competition: 'N1H', lang: 'en' }))
      .toBe('https://kpi.localhost/api2/pdf/ranking?season=2026&competition=N1H&lang=en')
  })
})

describe('migratedLegacyPdf (legacy links opening the documents of api2)', () => {
  it('maps the legacy page and its parameters to the document', () => {
    expect(migratedLegacyPdf('FeuillePresenceVisa.php', { S: '2026', Compet: 'N1H', equipe: '12', tz: 'Europe/Paris', extra: 'x' }))
      .toEqual({ document: 'presence', query: { season: '2026', competition: 'N1H', team: '12', tz: 'Europe/Paris', visa: '1' } })
    expect(migratedLegacyPdf('FeuilleControleEN.php', { season: '2026', compet: 'N1H', equipe: '%' }))
      .toEqual({ document: 'scrutineering-control', query: { season: '2026', competition: 'N1H', lang: 'en' } })
    expect(migratedLegacyPdf('FeuillePresenceNaissance.php', { S: '2026', Compet: 'N1H' })?.query.view).toBe('birthyear')
  })

  it('maps the game documents of the Documents page', () => {
    expect(migratedLegacyPdf('FeuilleMatchMulti.php', { S: '2026', listMatch: '1,2' }))
      .toEqual({ document: 'scoresheet', query: { season: '2026', games: '1,2' } })
    expect(migratedLegacyPdf('FeuilleListeMatchsEN.php', { S: '2026', idEvenement: '77' }))
      .toEqual({ document: 'games-list', query: { season: '2026', event: '77', lang: 'en' } })
  })

  it('leaves the pages not migrated yet to the signed legacy link', () => {
    expect(migratedLegacyPdf('FeuilleCltNiveauNiveau.php', { S: '2026' })).toBeNull()
  })
})

describe('publicPdfHref (public legacy PDF replaced by api2)', () => {
  const API2 = 'https://kpi.localhost/api2'

  it('points a migrated public page to the public route of api2', () => {
    expect(publicPdfHref(`${LEGACY}/PdfCltNiveauPhase.php?Compet=CF&S=2026&tz=Europe%2FParis`, LEGACY, API2))
      .toBe(`${API2}/pdf/ranking-phases?competition=CF&season=2026&tz=Europe%2FParis`)
    expect(publicPdfHref(`${LEGACY}/PdfCltChptDetail.php?Compet=N1H&S=2026`, LEGACY, API2))
      .toBe(`${API2}/pdf/ranking-team-detail?competition=N1H&season=2026`)
  })

  it('points the QR codes of an event to api2', () => {
    expect(publicPdfHref(`${LEGACY}/PdfQrCodeApp.php?Evt=77&S=2026`, LEGACY, API2))
      .toBe(`${API2}/pdf/qrcode-app?event=77&season=2026`)
  })

  it('adds the language of the user when the legacy URL has none', () => {
    expect(publicPdfHref(`${LEGACY}/PdfListeMatchs.php?S=2026&Compet=N1H`, LEGACY, API2, 'en'))
      .toBe(`${API2}/pdf/games-list?season=2026&competition=N1H&lang=en`)
  })

  it('keeps the other URLs unchanged', () => {
    expect(publicPdfHref(`${LEGACY}/PdfCltNiveauNiveau.php?S=2026`, LEGACY, API2)).toBe(`${LEGACY}/PdfCltNiveauNiveau.php?S=2026`)
    expect(publicPdfHref('https://evil.example/PdfCltChpt.php?S=2026', LEGACY, API2)).toBe('https://evil.example/PdfCltChpt.php?S=2026')
  })
})

describe('instancesJuryQuery (PDF_GOTENBERG.md § 7.2, INST-04)', () => {
  it('sends the 4 lines of the appeal jury, trimmed, empty lines included', () => {
    expect(instancesJuryQuery([
      { role: ' Président du jury ', name: 'MARTIN Élodie ' },
      { role: 'R1', name: '' },
      { role: '', name: '' },
    ])).toEqual({
      jury1_role: 'Président du jury', jury1_name: 'MARTIN Élodie',
      jury2_role: 'R1', jury2_name: '',
      jury3_role: '', jury3_name: '',
      jury4_role: '', jury4_name: '',
    })
  })

  it('keeps 4 members at most', () => {
    const member = { role: 'Membre', name: 'X' }
    expect(Object.keys(instancesJuryQuery([member, member, member, member, member]))).toHaveLength(2 * INSTANCES_JURY_SIZE)
  })
})
