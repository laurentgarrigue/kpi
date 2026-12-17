<template>
  <dialog
    ref="dialog"
    :aria-labelledby="titleId"
    class="m-auto max-h-[95dvh] w-[min(34rem,95vw)] overflow-y-auto rounded-xl bg-surface p-0 shadow-2xl backdrop:bg-black/60"
    data-testid="medal-share-dialog"
    @close="onClosed"
    @click="onBackdrop"
  >
    <div v-if="target" class="space-y-4 p-5 text-left">
      <header class="flex items-start justify-between gap-4">
        <div>
          <h2 :id="titleId" class="text-2xl font-bold leading-tight">
            {{ medal ? medalLabel(medal.medal, locale) : t('Medals.Share.Title') }}
          </h2>
          <p v-if="rarity" class="mt-1 text-sm text-gray-500" data-testid="medal-share-rarity">{{ rarity }}</p>
        </div>
        <button type="button" class="rounded p-1 hover:bg-gray-100" :aria-label="t('Medals.Share.Close')" data-testid="medal-share-close" @click="dialog?.close()">
          <UIcon name="i-heroicons-x-mark" class="size-6" aria-hidden="true" />
        </button>
      </header>

      <!-- Several attributions (a counter « ×n », both referees): which one first (§ 5.1) -->
      <template v-if="!token">
        <p class="text-sm">{{ t('Medals.Share.Choose') }}</p>
        <ul class="space-y-1.5">
          <li v-for="choice in target.choices" :key="choice.token">
            <button type="button" class="w-full rounded border border-line px-3 py-1.5 text-left hover:bg-gray-100" data-testid="medal-share-choice" @click="choose(choice.token)">
              {{ choice.label ?? holderName(holders.get(choice.token)) ?? '…' }}
            </button>
          </li>
        </ul>
      </template>

      <template v-else-if="medal">
        <img
          :src="card(format)"
          :alt="alt"
          width="1080"
          :height="format === 'story' ? 1920 : 1080"
          class="mx-auto max-h-[45dvh] w-auto rounded-lg shadow-md"
          data-testid="medal-share-preview"
        >
        <p class="text-sm" data-testid="medal-share-explanation">{{ medalExplanation(medal.medal, locale) }}</p>
        <fieldset class="flex flex-wrap items-center gap-2">
          <legend class="sr-only">{{ t('Medals.Share.Format') }}</legend>
          <label v-for="option in FORMATS" :key="option" class="cursor-pointer rounded-full border px-3 py-0.5 text-sm has-checked:border-bar has-checked:bg-bar has-checked:text-white has-focus-visible:ring-2">
            <input v-model="format" type="radio" name="medal-share-format" :value="option" class="sr-only">
            {{ t(`Medals.Share.${option}`) }}
          </label>
        </fieldset>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="flex items-center gap-1 rounded bg-bar px-3 py-1.5 text-white hover:opacity-90" data-testid="medal-share-native" @click="shareNatively">
            <UIcon name="i-heroicons-share" class="size-5" aria-hidden="true" />{{ t('Medals.Share.Share') }}
          </button>
          <a
            :href="objectUrls.get(format) ?? card(format)"
            :download="cardFileName(target.code, token, format)"
            class="flex items-center gap-1 rounded border border-line px-3 py-1.5 hover:bg-gray-100"
            data-analytics-category="Partage"
            data-analytics-action="telechargement"
            :data-analytics-name="target.code"
            :data-analytics-value="value"
            data-testid="medal-share-download"
          >
            <UIcon name="i-heroicons-arrow-down-tray" class="size-5" aria-hidden="true" />{{ t('Medals.Share.Download') }}
          </a>
          <button v-if="canCopy" type="button" class="flex items-center gap-1 rounded border border-line px-3 py-1.5 hover:bg-gray-100" data-testid="medal-share-copy" @click="copyLink">
            <UIcon name="i-heroicons-link" class="size-5" aria-hidden="true" />{{ copied ? t('Medals.Share.Copied') : t('Medals.Share.CopyLink') }}
          </button>
        </div>
        <ul v-if="showNetworks" class="flex flex-wrap gap-2" data-testid="medal-share-networks">
          <li v-for="link in networks" :key="link.id">
            <a
              :href="link.href"
              v-bind="link.id === 'email' ? {} : { target: '_blank', rel: 'noopener noreferrer' }"
              class="block rounded border border-line px-3 py-1 text-sm hover:bg-gray-100"
              data-analytics-category="Partage"
              :data-analytics-action="link.id"
              :data-analytics-name="target.code"
              :data-analytics-value="value"
            >{{ t(`Medals.Share.On.${link.id}`) }}</a>
          </li>
        </ul>
      </template>
      <p v-else-if="unavailable" class="text-sm">{{ t('Medals.Share.Unavailable') }}</p>
    </div>
  </dialog>
</template>

<script setup lang="ts">
import {
  cardFileName,
  cardUrl,
  type CardFormat,
  medalShareLinks,
  SHARE_FORMAT_VALUE,
  type ShareableMedal,
  type ShareSource,
  sharePageUrl,
  shareText,
} from '~/utils/medal-share-links'
import { shareDate, type MedalShareTarget } from '~/utils/medalShareChoices'
import { medalExplanation, medalLabel, medalName } from '~/utils/medals'

/**
 * The Médaille window (FEATURE_MEDAL_SHARING.md § 3, § 13), same behaviour as app3's: preview of the card, Carré /
 * Story, Partager (system share sheet with the image, otherwise links to the networks), Télécharger l'image, Copier
 * le lien. The shared address is the share page of the public website (§ 5.2). A native modal `<dialog>`: focus kept
 * inside, Échap closes, the focus goes back to the shield. `target` set opens it, `close` asks the host to clear it.
 */
interface Attribution extends ShareableMedal {
  available: true
  medal: ShareableMedal['medal'] & { explanation_fr: string, explanation_en: string, stars: number | null, rate: number | null }
  game: { date: string }
}

const FORMATS: readonly CardFormat[] = ['square', 'story']
const ORIGIN = 'app2'
const props = defineProps<{ target: MedalShareTarget | null }>()
const emit = defineEmits<{ close: [] }>()

const { t, locale } = useI18n()
const { apiBaseUrl, publicSiteUrl } = useRuntimeConfig().public
const { trackEvent } = useMatomo()
const titleId = useId()

const dialog = ref<HTMLDialogElement>()
const token = ref<string | null>(null)
const holders = shallowReactive(new Map<string, Attribution | null>())
const format = ref<CardFormat>('square')
const showNetworks = ref(false)
const copied = ref(false)
const canCopy = ref(false)
/** Cards fetched beforehand, so that the share sheet opens within the click (Safari needs it). */
const files = shallowReactive(new Map<CardFormat, File>())
const objectUrls = shallowReactive(new Map<CardFormat, string>())
let opener: HTMLElement | null = null

const medal = computed(() => (token.value ? holders.get(token.value) ?? null : null))
const unavailable = computed(() => token.value !== null && holders.has(token.value) && holders.get(token.value) === null)
const value = computed(() => SHARE_FORMAT_VALUE[format.value])
const rarity = computed(() => (medal.value?.medal.stars
  ? t('Medals.Stars', { n: medal.value.medal.stars, rate: (medal.value.medal.rate ?? 0).toLocaleString(locale.value, { maximumFractionDigits: 2 }) }, medal.value.medal.stars)
  : ''))
const card = (chosen: CardFormat) => (token.value ? cardUrl(apiBaseUrl, token.value, chosen, locale.value, ORIGIN) : '')
const page = (source: ShareSource) => (token.value && props.target ? sharePageUrl(publicSiteUrl, token.value, locale.value, { source, code: props.target.code, origin: ORIGIN }) : '')
const networks = computed(() => (medal.value && token.value ? medalShareLinks(medal.value, publicSiteUrl, locale.value, { token: token.value, origin: ORIGIN }) : []))
const holderName = (item: Attribution | null | undefined) => (item ? (item.holder.scope === 'team' ? item.holder.team.name : item.holder.display_name) ?? null : null)
/** § 6.1: « Supériorité — Théo Marchand, Nationale 1 Hommes, 13 mars 2027 » */
const alt = computed(() => {
  if (!medal.value) {
    return ''
  }
  return `${medalName(medal.value.medal, locale.value).main} — ${holderName(medal.value) ?? ''}, ${medal.value.competition.label}, ${shareDate(medal.value.game.date, locale.value)}`
})

async function loadAttribution(chosen: string) {
  if (holders.has(chosen)) {
    return
  }
  try {
    const response = await fetch(`${apiBaseUrl}/medals/shares/${chosen}`)
    const body = response.ok ? await response.json() as Attribution | { available: false } : null
    holders.set(chosen, body?.available ? body : null)
  } catch {
    holders.set(chosen, null)
  }
}

async function loadCard(chosen: CardFormat): Promise<File | null> {
  if (!token.value || !props.target || files.has(chosen)) {
    return files.get(chosen) ?? null
  }
  try {
    const response = await fetch(card(chosen))
    const file = new File([await response.blob()], cardFileName(props.target.code, token.value, chosen), { type: 'image/jpeg' })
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

async function choose(chosen: string) {
  token.value = chosen
  format.value = 'square'
  showNetworks.value = false
  copied.value = false
  forgetCards()
  await loadAttribution(chosen)
  void loadCard('square')
}

async function open(target: MedalShareTarget) {
  opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
  canCopy.value = typeof navigator.clipboard?.writeText === 'function'
  token.value = null
  trackEvent({ category: 'Médaille', action: 'ouvrir', name: target.code })
  if (!dialog.value?.open) {
    dialog.value?.showModal()
  }
  const [single, ...others] = target.choices
  if (single && others.length === 0) {
    await choose(single.token)
  } else {
    await Promise.all(target.choices.filter(choice => !choice.label).map(choice => loadAttribution(choice.token)))
  }
}

watch(() => props.target, (target) => {
  if (target) {
    void open(target)
  } else if (dialog.value?.open) {
    dialog.value.close()
  }
})
watch(format, chosen => void loadCard(chosen))

/** Closed by Échap, the Close button or a click outside: the host clears its target, the focus goes back. */
function onClosed() {
  forgetCards()
  token.value = null
  emit('close')
  opener?.focus()
  opener = null
}

function onBackdrop(event: MouseEvent) {
  if (event.target === dialog.value) {
    dialog.value?.close()
  }
}

function track(action: ShareSource) {
  if (props.target) {
    trackEvent({ category: 'Partage', action, name: props.target.code, value: value.value })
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
