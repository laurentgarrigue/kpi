import type { CmsMediaKeyword } from '~/types/cms'

/**
 * Keywords offered when tagging or filtering media (ADM-CMS-27): used ones and the starting list, most used first.
 * Shared by the media library, its dialogs and the media picker; `refresh()` after a save that may add some.
 */
export function useMediaKeywords() {
  const keywords = useState<CmsMediaKeyword[]>('cms-media-keywords', () => [])
  const cms = useCmsApi()

  async function refresh() {
    try {
      keywords.value = await cms.mediaKeywords()
    } catch {
      // Suggestions only: typing a keyword still works without them.
    }
  }

  return { keywords, refresh }
}
