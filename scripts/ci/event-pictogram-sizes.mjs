// EVI-13 (DOC/specs/public/FEATURE_EVENT_PICTOGRAM.md § 4–5) — every <EventPictogram> of app2, app3 and app4 is at
// least MIN_PICTOGRAM_PX wide. The size comes from the caller's Tailwind classes (size-N, or w-N with h-N).
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'

export const MIN_PICTOGRAM_PX = 18
export const PICTOGRAM_ROOTS = ['sources/app2', 'sources/app3', 'sources/app4']

const TAILWIND_SPACING_PX = 4
const SKIPPED_DIRECTORIES = new Set(['node_modules', '.nuxt', '.output', 'tests', 'coverage', 'dist'])
const PICTOGRAM_TAG = /<EventPictogram\b([^>]*)>/g
const CLASS_ATTRIBUTE = /\bclass="([^"]*)"/
const SIZE_CLASS = /^(?:size|w)-(\d+(?:\.5)?)$/

/** Size in px given by the classes of one usage, or null when none sets it. */
export function pictogramSizePx(classes) {
  const sizes = classes.split(/\s+/).map(name => SIZE_CLASS.exec(name)).filter(Boolean)
  return sizes.length ? Number(sizes[0][1]) * TAILWIND_SPACING_PX : null
}

/** Usages (`file:line px`) whose size is missing or under the minimum, in the given source text. */
export function undersizedUsages(source, file) {
  const found = []
  for (const match of source.matchAll(PICTOGRAM_TAG)) {
    const classes = CLASS_ATTRIBUTE.exec(match[1])?.[1] ?? ''
    const px = pictogramSizePx(classes)
    if (px === null || px < MIN_PICTOGRAM_PX) {
      const line = source.slice(0, match.index).split('\n').length
      found.push(`${file}:${line} ${px ?? 'sans taille'}`)
    }
  }
  return found
}

function vueFiles(directory) {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    if (entry.isDirectory()) return SKIPPED_DIRECTORIES.has(entry.name) ? [] : vueFiles(join(directory, entry.name))
    return entry.name.endsWith('.vue') ? [join(directory, entry.name)] : []
  })
}

/** Undersized usages across the repository. */
export function undersizedPictograms(repository, roots = PICTOGRAM_ROOTS) {
  return roots.flatMap(root => vueFiles(join(repository, root))
    .flatMap(file => undersizedUsages(readFileSync(file, 'utf8'), relative(repository, file))))
}
