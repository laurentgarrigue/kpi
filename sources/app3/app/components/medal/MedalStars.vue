<script setup lang="ts">
import { starsText, type MedalItem } from '~/utils/medals'

// Rarity stars of a medal, under its shield (FEATURE_MATCH_MEDALS.md § 13.6, MED-97); nothing without a measure.
const props = defineProps<{ item: MedalItem }>()
const { t, n } = useI18n()
const label = computed(() => (props.item.stars
  ? t('medals.stars', { n: props.item.stars, rate: n(props.item.rate ?? 0, { maximumFractionDigits: 2 }) }, props.item.stars)
  : ''))
</script>

<template>
  <span v-if="item.stars" class="block text-center text-xs leading-none tracking-[-0.05em] text-medal-gold" role="img" :aria-label="label" :title="label" data-testid="medal-stars">{{ starsText(item.stars) }}</span>
</template>
