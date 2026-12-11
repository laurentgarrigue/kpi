// When NuxtLink prefetches the payload of a page (APP3_LOAD_BOTS_STUDY.md § 4.1, PLT-09).
// Default is `visibility`: every link scrolled into view downloads its `_payload.json` and `/_nuxt` chunks, so a
// browser driven by a script (68 % of the traffic measured on 10/12/2026) triggers ~25 payload requests per page.
// On `interaction` (hover, focus), only a link a visitor is about to follow is prefetched.
export const LINK_PREFETCH_ON = { visibility: false, interaction: true } as const
