// Page meta of the editorial section (middleware/editorial.ts).
declare module '#app' {
  interface PageMeta {
    /** Menu, home blocks, redirections, categories: profile 1 only (PAGE_CMS.md § 2.1 and § 5, ADM-CMS-01). */
    editorialSuperAdmin?: boolean
  }
}

export {}
