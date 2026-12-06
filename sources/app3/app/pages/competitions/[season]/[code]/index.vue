<script setup lang="ts">
import type { CompetitionDetails } from '#kpi-layer/utils/results/types'
import { competitionPath, shownTab } from '~/utils/competitions'

// /competitions/{season}/{code} → the default tab given by api2 for the competition's profile (CMP-01, AFF-06).
defineOptions({ inheritAttrs: false })
const props = defineProps<{ competition: CompetitionDetails }>()
const route = useRoute()
const localePath = useLocalePath()
const tab = shownTab(props.competition, null)
if (tab) {
  await navigateTo({ path: localePath(competitionPath(props.competition.season, props.competition.code, tab)), query: route.query }, { redirectCode: 302 })
}
</script>

<template>
  <div />
</template>
