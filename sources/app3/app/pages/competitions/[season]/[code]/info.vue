<script setup lang="ts">
import type { CompetitionDetails } from '#kpi-layer/utils/results/types'

// Tab of the competition page: the content is shared with the event view (ResultsTabInfo).
// The article linked to the competition comes up under the dates, labelled « Article lié » (CMP-27).
const props = defineProps<{ competition: CompetitionDetails }>()
</script>

<template>
  <ResultsTabInfo :competition="competition">
    <template #linked>
      <ContentLinked kind="competition" :reference="`${props.competition.season}/${props.competition.code}`" section="news" news-heading="news.linkedArticle" />
    </template>
  </ResultsTabInfo>
</template>
