<template>
  <component
    :is="shareable ? 'button' : 'span'"
    :type="shareable ? 'button' : undefined"
    class="group relative inline-flex gap-2 rounded-lg align-middle text-sm leading-tight"
    :class="[stacked ? 'w-28 flex-col items-center text-center' : 'items-center', { 'cursor-pointer': shareable }]"
    :tabindex="shareable ? undefined : 0"
    :aria-label="shareable ? t('Medals.ShareLabel', { label: accessibleName }) : accessibleName"
    :data-medal="item.code"
    @click="shareable && emit('share')"
  >
    <MedalShield :item="item" :size="shieldSize" :count="count" />
    <span v-if="!compact" aria-hidden="true">
      <b class="font-semibold">{{ name.main }}</b><span v-if="name.english" class="text-gray-500 italic"> · {{ name.english }}</span>
    </span>
    <span
      role="tooltip"
      aria-hidden="true"
      class="pointer-events-none absolute bottom-full left-1/2 z-30 mb-2 hidden w-max max-w-64 -translate-x-1/2 rounded-md bg-bar px-2.5 py-2 text-left text-xs leading-snug text-white shadow-lg group-hover:block group-focus-visible:block"
    >
      <b v-if="compact" class="block">{{ label }}</b>{{ explanation }}<span v-if="stars" class="block text-on-bar-muted">{{ stars }}</span><span v-if="detail" class="block text-on-bar-muted">{{ detail }}</span>
    </span>
  </component>
</template>

<script setup lang="ts">
import { medalExplanation, medalLabel, medalName, type MedalItem } from '~/utils/medals'

// Medal pill (FEATURE_MATCH_MEDALS.md § 7): pictogram in its family shield (counter on it), double name, tooltip. `stacked`: name under the shield.
// `shareable`: a button opening the Médaille window, the tooltip kept on hover (FEATURE_MEDAL_SHARING.md § 3, § 13).
const props = withDefaults(defineProps<{ item: MedalItem, count?: number, detail?: string, compact?: boolean, stacked?: boolean, shareable?: boolean }>(), { count: 1, detail: '', compact: false, stacked: false, shareable: false })
const emit = defineEmits<{ share: [] }>()
const { locale, t } = useI18n()
const shieldSize = computed(() => (props.stacked ? 64 : props.compact ? 40 : 36))
const name = computed(() => medalName(props.item, locale.value))
const label = computed(() => medalLabel(props.item, locale.value))
const explanation = computed(() => medalExplanation(props.item, locale.value))
const stars = computed(() => (props.item.stars ? t('Medals.Stars', { n: props.item.stars, rate: (props.item.rate ?? 0).toLocaleString(locale.value, { maximumFractionDigits: 2 }) }, props.item.stars) : ''))
const accessibleName = computed(() => [props.count > 1 ? t('Medals.Times', { label: label.value, n: props.count }) : label.value, explanation.value, stars.value, props.detail].filter(Boolean).join('. '))
</script>
