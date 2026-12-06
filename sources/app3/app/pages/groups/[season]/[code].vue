<script setup lang="ts">
import { joinURL } from 'ufo'
import { GROUP_EVENT_MIN_SHARE, mainEvent } from '#kpi-layer/utils/results/events'
import type { GroupCompetitions, ResultsGame } from '#kpi-layer/utils/results/types'
import { AGGREGATE_TABS, competitionPath, groupLabel } from '~/utils/competitions'

// Group view: every game of a group's competitions (PAGE_EVENT_GROUP.md, GRP-*). A « Divers » group has no game:
// its competitions only, each to its Infos page, without tabs nor « Follow live » (PUBLIC_DISPLAY_RULES.md AFF-08).
const route = useRoute()
const { t, locale } = useI18n()
const localePath = useLocalePath()
const { app2BaseUrl } = useRuntimeConfig().public
const season = computed(() => String(route.params.season))
const code = computed(() => String(route.params.code))

const { data: list } = await useApiResource<GroupCompetitions>(() => `/group/${season.value}/${code.value}/competitions`)
// The group comes with its competitions: a « Divers » group is not in `/groups/{season}`.
const name = computed(() => {
  const group = list.value?.group
  return group?.libelle ? groupLabel({ ...group, libelle: group.libelle }, locale.value) : code.value
})
const misc = computed(() => list.value?.group.misc ?? false)
const current = computed(() => AGGREGATE_TABS.find(tab => route.path.endsWith(`/${tab}`)) ?? 'games')
const main = computed(() => mainEvent(list.value?.events ?? [], GROUP_EVENT_MIN_SHARE))

const competitions = computed(() => list.value?.competitions ?? [])
const chips = computed(() => competitions.value.map(competition => ({
  code: competition.code,
  label: competition.soustitre2 || competition.display_title,
  to: localePath(competitionPath(season.value, competition.code, current.value)),
  current: false,
})))
const tabs = computed(() => AGGREGATE_TABS.map(tab => ({ id: tab, to: localePath(`/groups/${season.value}/${code.value}/${tab}`) })))
const competitionHref = (game: ResultsGame) => localePath(competitionPath(season.value, game.c_code, 'games'))
const listPath = computed(() => `${localePath(`/competitions/${season.value}`)}?group=${code.value}`)

useSeoMeta({
  title: () => t('results.scopeTitle', { tab: t(`results.tab.${current.value}`), scope: `${name.value} ${season.value}` }),
  description: () => t('results.scopeDescription', { scope: `${name.value} ${season.value}` }),
})
// Cup phases in the pitch grid (CMP-17).
provideCupCompetitions(() => competitions.value)
</script>

<template>
  <div v-if="list" class="space-y-6">
    <SiteBreadcrumb :items="[{ label: $t('nav.home'), to: localePath('/') }, { label: $t('results.listTitle', { season }), to: listPath }, { label: name }]" />
    <ResultsScopeHeader kind="group" :title="name" :subtitle="season" :live-url="misc ? undefined : joinURL(app2BaseUrl, 'group', season, code)" />
    <ResultsEventBanner :events="list.events" :main="main" :scope="name" />
    <ul v-if="misc" class="divide-y divide-line border-y border-line" data-testid="misc-competitions">
      <li v-for="competition in competitions" :key="competition.code" class="py-3">
        <NuxtLink :to="localePath(competitionPath(season, competition.code, competition.default_tab ?? 'info'))" class="font-semibold text-navy hover:underline dark:text-ink">
          {{ competition.soustitre2 || competition.display_title }}
        </NuxtLink>
      </li>
    </ul>
    <template v-else>
      <ResultsCompetitionChips :items="chips" :all="{ to: localePath(`/groups/${season}/${code}/${current}`), current: true }" />
      <ResultsTabs :tabs="tabs" :current="current" />
      <NuxtPage
        :games-path="`/group/${season}/${code}/games`"
        :pdf-target="{ kind: 'games', season, competitions: competitions.map(competition => competition.code) }"
        :competition-href="competitionHref"
      />
    </template>
  </div>
</template>
