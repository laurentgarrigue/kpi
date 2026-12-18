<script setup lang="ts">
import { starsText, type MedalVisual } from '~/utils/medals'

// Rarity stars of a medal, above its shield (FEATURE_MATCH_MEDALS.md § 13.6, § 13.10); nothing without a measure.
const props = withDefaults(defineProps<{ item: MedalVisual, size?: number }>(), { size: 56 })
const MIN_FONT_PX = 9
const FONT_RATIO = 0.2
const fontSize = computed(() => `${Math.max(MIN_FONT_PX, Math.round(props.size * FONT_RATIO))}px`)
const { t, n } = useI18n()
const label = computed(() => (props.item.stars
  ? t('medals.stars', { n: props.item.stars, rate: n(props.item.rate ?? 0, { maximumFractionDigits: 2 }) }, props.item.stars)
  : ''))
</script>

<template>
  <span v-if="item.stars" class="block text-center leading-none tracking-[-0.05em] text-medal-gold" :style="{ fontSize }" role="img" :aria-label="label" :title="label" data-testid="medal-stars">{{ starsText(item.stars) }}</span>
</template>
