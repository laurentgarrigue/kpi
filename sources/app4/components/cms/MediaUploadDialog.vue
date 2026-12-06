<script setup lang="ts">
import type { CmsAlbum, CmsMedia } from '~/types/cms'
import { formatBytes, validationErrors } from '~/utils/cms'

// Upload dialog of the media library and of the media picker (PAGE_CMS.md § 4, ADM-CMS-22/23/27/29): the album,
// alternative texts, credit, keywords and photo reduction chosen here apply to every file. The album titles fill the
// alternative texts as long as they are untouched. `uploaded` gives the media created.
const props = defineProps<{ files: File[], albums: CmsAlbum[], albumId: number | null }>()
const emit = defineEmits<{ close: [], uploaded: [media: CmsMedia[]] }>()
const { t, locale } = useI18n()
const toast = useToast()
const cms = useCmsApi()
const { keywords: knownKeywords, refresh: refreshKeywords } = useMediaKeywords()

const NO_ALBUM = 'none'
const album = ref(NO_ALBUM)
const altFr = ref('')
const altEn = ref('')
const credit = ref('')
const keywords = ref<string[]>([])
const resize = ref(true)
const errors = ref<Record<string, string>>({})
const uploading = ref(false)
/** Texts last filled from an album: replaced on the next album change only if the user left them as they were. */
let filled = { fr: '', en: '' }

const open = computed(() => props.files.length > 0)
const albumChoices = computed(() => [{ label: t('cms.media.no_album'), value: NO_ALBUM }, ...props.albums.map(item => ({ label: item.title_fr, value: String(item.id) }))])
const hasImages = computed(() => props.files.some(file => file.type.startsWith('image/')))

function fillFromAlbum(value: string) {
  const chosen = props.albums.find(item => String(item.id) === value)
  const titles = { fr: chosen?.title_fr ?? '', en: chosen?.title_en ?? '' }
  if (altFr.value === filled.fr) altFr.value = titles.fr
  if (altEn.value === filled.en) altEn.value = titles.en
  filled = titles
}

function reset() {
  altFr.value = ''
  altEn.value = ''
  credit.value = ''
  keywords.value = []
  resize.value = true
  errors.value = {}
  filled = { fr: '', en: '' }
  album.value = props.albumId === null ? NO_ALBUM : String(props.albumId)
  fillFromAlbum(album.value)
}

async function send() {
  errors.value = {}
  if (hasImages.value && !altFr.value.trim()) {
    errors.value = { alt_fr: 'required' }
    return
  }
  const meta = {
    alt_fr: altFr.value, alt_en: altEn.value, credit: credit.value, resize: resize.value ? '1' : '0',
    ...(album.value === NO_ALBUM ? {} : { album_id: album.value }),
    ...(keywords.value.length > 0 ? { keywords: keywords.value } : {}),
  }
  uploading.value = true
  const sent: CmsMedia[] = []
  try {
    for (const file of props.files) {
      try {
        sent.push(await cms.uploadMedia(file, meta))
      } catch (failure) {
        const fieldErrors = validationErrors(failure)
        const code = fieldErrors.file
        if (fieldErrors.keywords) errors.value = { keywords: fieldErrors.keywords }
        toast.add({ title: file.name, description: code ? t(`cms.errors.file_${code}`) : t('common.error'), color: 'error', duration: 5000 })
      }
    }
  } finally {
    uploading.value = false
  }
  if (sent.length > 0) {
    toast.add({ title: t('common.success'), description: t('cms.media.uploaded', { n: sent.length }, sent.length), color: 'success', duration: 3000 })
    if (keywords.value.length > 0) refreshKeywords()
  }
  emit('uploaded', sent)
}

watch(album, fillFromAlbum)
watch(open, (isOpen) => {
  if (!isOpen) return
  reset()
  refreshKeywords()
}, { immediate: true })
</script>

<template>
  <AdminModal :open="open" :title="t('cms.media.upload_title', { n: files.length }, files.length)" max-width="lg" @close="emit('close')">
    <form class="space-y-3" data-testid="media-upload-dialog" @submit.prevent="send">
      <ul class="max-h-32 space-y-1 overflow-y-auto text-sm" data-testid="media-upload-files">
        <li v-for="file in files" :key="file.name + file.size" class="flex justify-between gap-3">
          <span class="truncate">{{ file.name }}</span>
          <span class="shrink-0 text-header-600 dark:text-header-300">{{ formatBytes(file.size, locale === 'en' ? 'en-GB' : 'fr-FR') }}</span>
        </li>
      </ul>
      <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.media.applies_to_all') }}</p>
      <UFormField :label="t('cms.media.album')">
        <!-- Not portalled to <body>, where it would open under AdminModal (z-9999); z-50 keeps it above the fields under it. -->
        <USelect v-model="album" :items="albumChoices" :portal="false" :ui="{ content: 'z-50' }" class="w-full" data-testid="media-upload-album" />
      </UFormField>
      <UFormField :label="t('cms.media.alt_fr')" :required="hasImages" :error="errors.alt_fr ? t(`cms.errors.${errors.alt_fr}`) : undefined">
        <UInput v-model="altFr" class="w-full" data-testid="media-upload-alt-fr" />
      </UFormField>
      <UFormField :label="t('cms.media.alt_en')">
        <UInput v-model="altEn" class="w-full" data-testid="media-upload-alt-en" />
      </UFormField>
      <UFormField :label="t('cms.media.credit')">
        <UInput v-model="credit" class="w-full" data-testid="media-upload-credit" />
      </UFormField>
      <UFormField :label="t('cms.media.keywords')" :help="t('cms.media.keywords_help')" :error="errors.keywords ? t(`cms.errors.${errors.keywords}`) : undefined">
        <CmsKeywordsInput v-model="keywords" :suggestions="knownKeywords.map(item => item.keyword)" data-testid="media-upload-keywords" />
      </UFormField>
      <UCheckbox v-model="resize" :label="t('cms.media.resize')" :description="t('cms.media.resize_help')" data-testid="media-upload-resize" />
      <div class="flex justify-end gap-2">
        <UButton variant="outline" :disabled="uploading" @click="emit('close')">{{ t('common.cancel') }}</UButton>
        <UButton type="submit" icon="heroicons:arrow-up-tray" :loading="uploading">{{ t('cms.media.upload') }}</UButton>
      </div>
    </form>
  </AdminModal>
</template>
