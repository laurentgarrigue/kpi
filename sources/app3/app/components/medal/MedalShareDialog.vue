<script setup lang="ts">
import { NEW_TAB_ATTRS } from '~/utils/links'
import { cardAlt, type SharedMedal } from '~/utils/medal-shares'
import {
  cardFileName,
  cardUrl,
  type CardFormat,
  type MedalShareRequest,
  medalShareLinks,
  SHARE_FORMAT_VALUE,
  type ShareSource,
  sharePageUrl,
  shareText,
} from '~/utils/medal-share-links'
import { medalExplanation, medalName } from '~/utils/medals'

/**
 * The Médaille window (FEATURE_MEDAL_SHARING.md § 3, § 13): preview of the card, Carré / Story, then Partager (the
 * system share sheet with the image when the browser shares files, otherwise links to the networks), Télécharger
 * l'image, Copier le lien. A native modal `<dialog>`: focus kept inside, Échap closes; the focus goes back to the
 * element that opened it. `share` set opens it, `close` asks the page to clear it.
 */
const props = defineProps<{ share: MedalShareRequest | null }>()
const emit = defineEmits<{ close: [] }>()

const { t, n, locale } = useI18n()
const language = useLanguageTag()
const { api2BaseUrl, i18n } = useRuntimeConfig().public
const api2 = useApi2()
const { trackEvent } = useMatomo()

const dialog = ref<HTMLDialogElement>()
const medal = ref<(SharedMedal & { available: true }) | null>(null)
/** The attribution was read and is no longer shared (withdrawn, unpublished, api2 unreachable). */
const unavailable = ref(false)
const format = ref<CardFormat>('square')
const showNetworks = ref(false)
const copied = ref(false)
const canCopy = ref(false)
/** Cards fetched on opening, so that the share sheet opens within the click (Safari needs it). */
const files = shallowReactive(new Map<CardFormat, File>())
const objectUrls = shallowReactive(new Map<CardFormat, string>())
let opener: HTMLElement | null = null

const name = computed(() => (medal.value ? medalName(medal.value.medal, locale.value) : null))
const rarity = computed(() => (medal.value?.medal.stars
  ? t('medals.stars', { n: medal.value.medal.stars, rate: n(medal.value.medal.rate ?? 0, { maximumFractionDigits: 2 }) }, medal.value.medal.stars)
  : ''))
const card = (chosen: CardFormat) => (props.share ? cardUrl(api2BaseUrl, props.share.token, chosen, locale.value, props.share.origin) : '')
const fileName = computed(() => (props.share ? cardFileName(props.share.code, props.share.token, format.value) : ''))
const value = computed(() => SHARE_FORMAT_VALUE[format.value])
const page = (source: ShareSource) => (props.share ? sharePageUrl(i18n.baseUrl, props.share.token, locale.value, { source, code: props.share.code, origin: props.share.origin }) : '')
const networks = computed(() => (medal.value && props.share ? medalShareLinks(medal.value, i18n.baseUrl, locale.value, props.share) : []))

function track(action: ShareSource) {
  if (props.share) {
    trackEvent({ category: 'Partage', action, name: props.share.code, value: value.value })
  }
}

async function loadCard(chosen: CardFormat): Promise<File | null> {
  if (!props.share || files.has(chosen)) {
    return files.get(chosen) ?? null
  }
  try {
    const response = await fetch(card(chosen))
    const file = new File([await response.blob()], cardFileName(props.share.code, props.share.token, chosen), { type: 'image/jpeg' })
    files.set(chosen, file)
    objectUrls.set(chosen, URL.createObjectURL(file))
    return file
  } catch {
    return null
  }
}

function forgetCards() {
  objectUrls.forEach(url => URL.revokeObjectURL(url))
  objectUrls.clear()
  files.clear()
}

async function open(share: MedalShareRequest) {
  opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
  format.value = 'square'
  showNetworks.value = false
  copied.value = false
  canCopy.value = typeof navigator.clipboard?.writeText === 'function'
  medal.value = null
  unavailable.value = false
  forgetCards()
  trackEvent({ category: 'Médaille', action: 'ouvrir', name: share.code })
  if (!dialog.value?.open) {
    dialog.value?.showModal()
  }
  try {
    const found = await api2<SharedMedal>(`/medals/shares/${share.token}`)
    medal.value = found.available ? found : null
  } catch {
    medal.value = null
  }
  unavailable.value = medal.value === null
  void loadCard('square')
}

watch(() => props.share, (share) => {
  if (share) {
    void open(share)
  } else if (dialog.value?.open) {
    dialog.value.close()
  }
})
watch(format, chosen => void loadCard(chosen))

/** Closed by Échap, the Close button or a click outside: the page clears its request, the focus goes back. */
function onClosed() {
  forgetCards()
  emit('close')
  opener?.focus()
  opener = null
}

function onBackdrop(event: MouseEvent) {
  if (event.target === dialog.value) {
    dialog.value?.close()
  }
}

async function shareNatively() {
  if (!medal.value) {
    return
  }
  const file = typeof navigator.canShare === 'function' ? await loadCard(format.value) : null
  if (!file || !navigator.canShare({ files: [file] })) {
    showNetworks.value = true
    return
  }
  try {
    await navigator.share({ files: [file], text: shareText(medal.value, locale.value), url: page('natif') })
    track('natif')
  } catch {
    // Closed by the visitor: nothing shared.
  }
}

async function copyLink() {
  await navigator.clipboard.writeText(page('copie'))
  copied.value = true
  track('copie')
}

onBeforeUnmount(forgetCards)
</script>

<template>
  <dialog
    ref="dialog"
    aria-labelledby="medal-share-dialog-title"
    class="m-auto max-h-[95dvh] w-[min(34rem,95vw)] overflow-y-auto rounded-xl bg-surface p-0 text-ink shadow-2xl backdrop:bg-navy/60"
    data-testid="medal-share-dialog"
    @close="onClosed"
    @click="onBackdrop"
  >
    <div v-if="share" class="space-y-4 p-5">
      <header class="flex items-start justify-between gap-4">
        <div>
          <h2 id="medal-share-dialog-title" class="text-[1.875rem] leading-none text-navy dark:text-ink">
            <template v-if="name">{{ name.main }}<template v-if="name.english"> · {{ name.english }}</template></template>
            <template v-else>{{ $t('medalShare.dialog.title') }}</template>
          </h2>
          <p v-if="rarity" class="mt-1 text-sm text-muted" data-testid="medal-share-dialog-rarity">{{ rarity }}</p>
        </div>
        <button type="button" class="rounded p-1 hover:bg-wash" :aria-label="$t('medalShare.dialog.close')" data-testid="medal-share-close" @click="dialog?.close()">
          <UIcon name="i-heroicons-x-mark" class="size-6" aria-hidden="true" />
        </button>
      </header>
      <template v-if="medal">
        <img
          :src="card(format)"
          :alt="cardAlt(medal, locale, language)"
          :width="1080"
          :height="format === 'story' ? 1920 : 1080"
          class="mx-auto max-h-[45dvh] w-auto rounded-lg shadow-md"
          data-testid="medal-share-preview"
        >
        <p class="text-sm" data-testid="medal-share-dialog-explanation">{{ medalExplanation(medal.medal, locale) }}</p>
        <fieldset class="flex flex-wrap items-center gap-2">
          <legend class="sr-only">{{ $t('medalShare.dialog.format') }}</legend>
          <label v-for="option in (['square', 'story'] as const)" :key="option" class="cursor-pointer rounded-full border px-3 py-0.5 text-sm has-checked:border-navy has-checked:bg-navy has-checked:text-white has-focus-visible:ring-2">
            <input v-model="format" type="radio" name="medal-share-format" :value="option" class="sr-only">
            {{ $t(`medalShare.dialog.${option}`) }}
          </label>
        </fieldset>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="flex items-center gap-1 rounded bg-navy px-3 py-1.5 text-white hover:opacity-90" data-testid="medal-share-native" @click="shareNatively">
            <UIcon name="i-heroicons-share" class="size-5" aria-hidden="true" />{{ $t('medalShare.dialog.share') }}
          </button>
          <a
            :href="objectUrls.get(format) ?? card(format)"
            :download="fileName"
            class="flex items-center gap-1 rounded border border-line px-3 py-1.5 hover:bg-wash"
            data-analytics-category="Partage"
            data-analytics-action="telechargement"
            :data-analytics-name="share.code"
            :data-analytics-value="value"
            data-testid="medal-share-download"
          >
            <UIcon name="i-heroicons-arrow-down-tray" class="size-5" aria-hidden="true" />{{ $t('medalShare.dialog.download') }}
          </a>
          <button v-if="canCopy" type="button" class="flex items-center gap-1 rounded border border-line px-3 py-1.5 hover:bg-wash" data-testid="medal-share-copy" @click="copyLink">
            <UIcon name="i-heroicons-link" class="size-5" aria-hidden="true" />{{ copied ? $t('medalShare.dialog.copied') : $t('medalShare.dialog.copyLink') }}
          </button>
        </div>
        <ul v-if="showNetworks" class="flex flex-wrap gap-2" data-testid="medal-share-networks">
          <li v-for="link in networks" :key="link.id">
            <a
              :href="link.href"
              v-bind="link.id === 'email' ? {} : NEW_TAB_ATTRS"
              class="block rounded border border-line px-3 py-1 text-sm hover:bg-wash"
              data-analytics-category="Partage"
              :data-analytics-action="link.id"
              :data-analytics-name="share.code"
              :data-analytics-value="value"
            >
              {{ $t(`medalShare.dialog.on.${link.id}`) }}<span v-if="link.id !== 'email'" class="sr-only"> {{ $t('a11y.newTab') }}</span>
            </a>
          </li>
        </ul>
      </template>
      <p v-else-if="unavailable" class="text-sm" data-testid="medal-share-unavailable">{{ $t('medalShare.dialog.unavailable') }}</p>
    </div>
  </dialog>
</template>
