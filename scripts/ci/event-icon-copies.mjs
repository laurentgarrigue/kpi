// Copies of the event pictogram (FEATURE_EVENT_PICTOGRAM.md § 3, EVI-01): one source in kpi-layer, identical copies
// in app2, app4, the brand kit and the PDF assets. `node scripts/ci/event-icon-copies.mjs` checks them,
// `--sync` rewrites them from the source (`make event_icon_sync`).
import { copyFileSync, existsSync, mkdirSync, readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

export const EVENT_ICON_SOURCE = 'sources/kpi-layer/app/assets/icons/event.svg'
export const EVENT_ICON_COPIES = [
  'sources/app2/assets/icons/event.svg',
  'sources/app4/assets/icons/event.svg',
  'sources/kpi-layer/public/img/brand/event.svg',
  'sources/api2/assets/pdf/img/event.svg',
]

/** Copies (repository-relative paths) missing or different from the source. */
export function differingCopies(root, copies = EVENT_ICON_COPIES) {
  const source = readFileSync(join(root, EVENT_ICON_SOURCE))
  return copies.filter((copy) => {
    const path = join(root, copy)
    return !existsSync(path) || !readFileSync(path).equals(source)
  })
}

/** Rewrites every copy from the source. */
export function syncCopies(root, copies = EVENT_ICON_COPIES) {
  for (const copy of copies) {
    mkdirSync(dirname(join(root, copy)), { recursive: true })
    copyFileSync(join(root, EVENT_ICON_SOURCE), join(root, copy))
  }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..')
  if (process.argv.includes('--sync')) {
    syncCopies(root)
    console.log(`Pictogramme de l'événement recopié dans ${EVENT_ICON_COPIES.length} fichiers : relire puis commiter.`)
  } else {
    const differing = differingCopies(root)
    if (differing.length > 0) {
      console.error(`Copies du pictogramme différentes de ${EVENT_ICON_SOURCE} : ${differing.join(', ')}. Lancer make event_icon_sync.`)
      process.exit(1)
    }
  }
}
