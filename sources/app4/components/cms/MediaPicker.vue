<script setup lang="ts">
import type { CmsAlbum, CmsMedia, CmsMediaFilters } from '~/types/cms'
import { MEDIA_ACCEPT, mediaSrc } from '~/utils/cms'

// Media library in a modal (PAGE_CMS.md § 4): search and filters (ADM-CMS-28), pick an existing file, or send new
// ones through the upload dialog of the media library (ADM-CMS-29): a single file sent is picked at once.
// `type` restricts the library to images or documents (image to replace, document of a link).
const props = defineProps<{ open: boolean, type?: 'image' | 'document' }>()
const emit = defineEmits<{ close: [], select: [media: CmsMedia] }>()
const { t } = useI18n()
const cms = useCmsApi()
const { keywords, refresh: refreshKeywords } = useMediaKeywords()
const { legacyBaseUrl } = useRuntimeConfig().public

const emptyFilters = (): CmsMediaFilters => ({ q: '', type: props.type ?? '', album: '', keyword: '' })
const filters = ref<CmsMediaFilters>(emptyFilters())
const items = ref<CmsMedia[]>([])
const albums = ref<CmsAlbum[]>([])
const page = ref(1)
const pages = ref(1)
const loading = ref(false)
const pendingFiles = ref<File[]>([])

async function load() {
  loading.value = true
  try {
    const params = Object.fromEntries(Object.entries({ ...filters.value, page: page.value }).filter(([, value]) => value !== ''))
    const result = await cms.media(params)
    items.value = result.items
    pages.value = result.pages
  } finally {
    loading.value = false
  }
}

async function loadAlbums() {
  try {
    albums.value = await cms.albums()
  } catch {
    albums.value = [] // the album filter stays empty; the library still works
  }
}

function onFiles(event: Event) {
  const input = event.target as HTMLInputElement
  if (input.files?.length) pendingFiles.value = Array.from(input.files)
  input.value = '' // the same files can be chosen again
}

/** One file: it is the one wanted. Several: shown first in the grid, the search cleared, to pick one. */
async function onUploaded(media: CmsMedia[]) {
  pendingFiles.value = []
  if (media.length === 1) {
    emit('select', media[0]!)
    return
  }
  if (media.length > 1) {
    filters.value = emptyFilters() // reloads the grid
    await loadAlbums()
  }
}

// A new search starts at page 1; both changes in the same tick load the grid once.
watch(filters, () => { page.value = 1 }, { deep: true })
watch([filters, page], () => { if (props.open) load() }, { deep: true })
watch(() => props.open, (open) => {
  if (!open) return
  filters.value = emptyFilters()
  Promise.all([loadAlbums(), refreshKeywords()])
})
</script>

<template>
  <AdminModal :open="open" :title="t('cms.media.pick')" max-width="3xl" @close="emit('close')">
    <div class="space-y-4">
      <div class="flex flex-wrap items-start gap-3">
        <CmsMediaFilters v-model="filters" :albums="albums" :keywords="keywords" :fixed-type="!!type" class="flex-1" />
        <label class="inline-flex cursor-pointer items-center gap-1 rounded-md bg-primary-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-primary-700">
          <UIcon name="heroicons:arrow-up-tray" class="h-4 w-4" />
          {{ t('cms.media.upload_files') }}
          <input type="file" multiple :accept="MEDIA_ACCEPT" class="sr-only" data-testid="media-file" @change="onFiles">
        </label>
      </div>
      <div v-if="loading" class="py-6 text-center text-header-600 dark:text-header-300">{{ t('common.loading') }}</div>
      <p v-else-if="items.length === 0" class="py-6 text-center text-header-600 dark:text-header-300">{{ t('cms.media.no_result') }}</p>
      <ul v-else class="grid grid-cols-3 gap-3 sm:grid-cols-5" data-testid="media-picker-grid">
        <li v-for="media in items" :key="media.id">
          <button type="button" class="w-full rounded border border-header-200 dark:border-header-700 p-1 hover:ring-2 hover:ring-primary-500" :title="media.name" @click="emit('select', media)">
            <img v-if="media.mime.startsWith('image/')" :src="mediaSrc(media.thumbnail, legacyBaseUrl)" :alt="media.alt_fr" class="h-24 w-full object-cover">
            <span v-else class="flex h-24 flex-col items-center justify-center gap-2 text-sm">
              <CmsDocumentBadge :name="media.name" large />
              <span class="w-full truncate">{{ media.name }}</span>
            </span>
          </button>
        </li>
      </ul>
      <CmsPager v-if="pages > 1" v-model:page="page" :pages="pages" />
    </div>
    <!-- Inside the picker: its modal is teleported after the picker's, so it opens above it. -->
    <CmsMediaUploadDialog :files="pendingFiles" :albums="albums" :album-id="filters.album ? Number(filters.album) : null" @close="pendingFiles = []" @uploaded="onUploaded" />
  </AdminModal>
</template>
