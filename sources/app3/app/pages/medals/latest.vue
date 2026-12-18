<script setup lang="ts">
import { joinURL } from 'ufo'
import { NEW_TAB_ATTRS } from '~/utils/links'
import {
  attributionHolder,
  LATEST_SCOPES,
  latestGroups,
  latestQuery,
  periodTitle,
  wantsRareOnly,
  type AttributionScope,
  type LatestPage,
  type MedalAttribution,
} from '~/utils/medal-shares'
import type { MedalShareRequest } from '~/utils/medal-share-links'
import { medalName } from '~/utils/medals'

// « Dernières médailles » (FEATURE_MEDAL_SHARING.md § 9): the attributions published on app3, by weekend then by
// competition. The filters are links (they work without JavaScript, § 13).
const route = useRoute()
const { t, locale } = useI18n()
const localePath = useLocalePath()
const language = useLanguageTag()
const { app2BaseUrl } = useRuntimeConfig().public

const queryText = (name: string) => (typeof route.query[name] === 'string' ? route.query[name] : undefined)
const season = computed(() => queryText('season'))
const scope = computed(() => LATEST_SCOPES.find(item => item === queryText('scope')))
const before = computed(() => queryText('before'))
const rareChoice = computed(() => queryText('rare'))
const filters = computed(() => ({ season: season.value, scope: scope.value, before: before.value }))

const { data: requested } = await useApiResource<LatestPage>(() => latestQuery({ ...filters.value, rare: rareChoice.value === '1' }), { notFoundIsError: false })
// LATEST-04: without a choice of the visitor, a crowded weekend reloads the page with the rare medals only.
const autoRare = computed(() => rareChoice.value === undefined && wantsRareOnly(undefined, requested.value?.items ?? []))
const { data: rarePage } = await useApiResource<LatestPage>(
  () => (autoRare.value ? latestQuery({ ...filters.value, season: requested.value?.season ?? undefined, rare: true }) : null),
  { notFoundIsError: false },
)
const page = computed(() => (autoRare.value ? rarePage.value : requested.value))
const rareOnly = computed(() => autoRare.value || rareChoice.value === '1')
const { catalog } = await useMedalCatalog(computed(() => page.value?.season ?? null))
const groups = computed(() => latestGroups(page.value?.items ?? [], (catalog.value?.items ?? []).map(item => item.code)))
const shownSeason = computed(() => page.value?.season ?? undefined)

/** A link of the page with the filters kept, some of them changed. */
function linkWith(changes: { scope?: AttributionScope | null, rare?: '0' | '1' | null, before?: string | null, season?: string }) {
  const query = {
    season: changes.season ?? shownSeason.value,
    scope: changes.scope === null ? undefined : changes.scope ?? scope.value,
    rare: changes.rare === null ? undefined : changes.rare ?? rareChoice.value,
    before: changes.before === null ? undefined : changes.before ?? undefined,
  }
  return { path: localePath('/medals/latest'), query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined)) }
}
const scopeLinks = computed(() => [null, ...LATEST_SCOPES].map(item => ({
  label: t(`medalShare.latest.scope.${item ?? 'all'}`),
  to: linkWith({ scope: item, rare: null, before: null }),
  current: (item ?? undefined) === scope.value,
})))
const rareLink = computed(() => linkWith({ rare: rareOnly.value ? '0' : '1', before: null }))
const sharing = ref<MedalShareRequest | null>(null)
const shareLabel = (item: MedalAttribution) => t('medalShare.shieldLabel', { label: `${medalName(item.medal, locale.value).main}, ${attributionHolder(item).name}` })
const score = (game: { score_a: number | null, score_b: number | null }) => `${game.score_a ?? ''} – ${game.score_b ?? ''}`

useSeoMeta({ title: () => t('medalShare.latest.title'), description: () => t('medalShare.latest.description') })
</script>

<template>
  <div class="pb-14">
    <SiteBreadcrumb :items="[{ label: $t('nav.home'), to: localePath('/') }, { label: $t('nav.medals'), to: localePath('/medals') }, { label: $t('medalShare.latest.title') }]" />
    <SitePageHeading :title="$t('medalShare.latest.title')" :intro="$t('medalShare.latest.intro')" />
    <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm">
      <nav v-if="(page?.seasons.length ?? 0) > 1" :aria-label="$t('medals.page.season')" class="flex flex-wrap gap-2" data-testid="latest-seasons">
        <NuxtLink
          v-for="item in page!.seasons"
          :key="item"
          :to="{ path: localePath('/medals/latest'), query: { season: item } }"
          :aria-current="item === shownSeason ? 'page' : undefined"
          class="rounded-full border px-3 py-1"
          :class="item === shownSeason ? 'border-navy bg-navy text-white' : 'border-line hover:bg-wash'"
        >{{ item }}</NuxtLink>
      </nav>
      <nav :aria-label="$t('medalShare.latest.filters')" class="flex flex-wrap gap-2" data-testid="latest-scopes">
        <NuxtLink
          v-for="link in scopeLinks"
          :key="link.label"
          :to="link.to"
          :aria-current="link.current ? 'page' : undefined"
          class="rounded-full border px-3 py-1"
          :class="link.current ? 'border-navy bg-navy text-white' : 'border-line hover:bg-wash'"
        >{{ link.label }}</NuxtLink>
      </nav>
      <NuxtLink :to="rareLink" role="checkbox" :aria-checked="rareOnly ? 'true' : 'false'" class="inline-flex items-center gap-2" data-testid="latest-rare">
        <span class="grid size-4 place-items-center rounded border border-navy text-[0.7rem] leading-none" aria-hidden="true">{{ rareOnly ? '✓' : '' }}</span>
        {{ $t('medalShare.latest.rareOnly') }}
      </NuxtLink>
    </div>
    <p v-if="groups.length === 0" class="mt-8" data-testid="latest-empty">
      {{ $t('medalShare.latest.empty') }}
      <NuxtLink :to="localePath('/medals')" class="underline">{{ $t('medalShare.howMedals') }}</NuxtLink>
    </p>
    <section v-for="group in groups" :key="group.period.start" class="mt-10" data-testid="latest-period">
      <h2 class="text-[1.875rem] leading-none text-kpi-blue-700">{{ $t(periodTitle(group.period, language).key, { dates: periodTitle(group.period, language).dates }) }}</h2>
      <section v-for="entry in group.competitions" :key="`${entry.competition.season}/${entry.competition.code}`" class="mt-5" data-testid="latest-competition">
        <div class="flex flex-wrap items-baseline gap-x-3 border-b border-line pb-1">
          <h3 class="font-sans text-lg font-bold">{{ entry.competition.label }}</h3>
          <span v-if="entry.competition.venue" class="text-sm text-muted">{{ entry.competition.venue }}</span>
          <span class="flex gap-3 text-sm" data-testid="latest-competition-links">
            <NuxtLink :to="localePath(`/competitions/${entry.competition.season}/${entry.competition.code}`)" class="underline">{{ $t('medalShare.latest.competition') }}</NuxtLink>
            <NuxtLink v-if="entry.competition.event_id" :to="localePath(`/events/${entry.competition.event_id}`)" class="underline">{{ $t('medalShare.event') }}</NuxtLink>
          </span>
        </div>
        <ul>
          <li
            v-for="item in entry.items"
            :key="item.share_token"
            class="grid grid-cols-[3.5rem_minmax(0,1fr)_auto] items-center gap-x-4 border-b border-line py-3"
            :data-token="item.share_token"
            :data-scope="item.holder.scope"
            data-testid="latest-row"
          >
            <MedalShield :item="item.medal" :size="56" class="row-span-3" />
            <b class="font-sans">{{ medalName(item.medal, locale).main }}<template v-if="medalName(item.medal, locale).english"> · {{ medalName(item.medal, locale).english }}</template></b>
            <span><template v-if="attributionHolder(item).number"><span class="text-muted">#{{ attributionHolder(item).number }}</span>{{ ' ' }}</template>{{ attributionHolder(item).name }}<template v-if="attributionHolder(item).team"> · {{ attributionHolder(item).team }}</template></span>
            <a :href="joinURL(app2BaseUrl, 'game', String(item.game.id))" v-bind="NEW_TAB_ATTRS" class="text-sm text-muted underline decoration-dotted underline-offset-4" data-testid="latest-game">
              {{ item.game.team_a.name }} {{ score(item.game) }} {{ item.game.team_b.name }}<span class="sr-only">, {{ $t('results.gameSheet') }} {{ $t('a11y.newTab') }}</span>
            </a>
            <button
              type="button"
              class="col-start-3 row-span-3 row-start-1 flex items-center gap-1 rounded border border-line px-3 py-1 text-sm hover:bg-wash"
              :aria-label="shareLabel(item)"
              data-testid="medal-share-open"
              @click="sharing = { token: item.share_token, code: item.medal.code, origin: 'dernieres' }"
            >
              <UIcon name="i-heroicons-share" class="size-4" aria-hidden="true" /><span class="max-sm:sr-only">{{ $t('medalShare.open') }}</span>
            </button>
          </li>
        </ul>
      </section>
    </section>
    <p v-if="page?.next" class="mt-8">
      <NuxtLink :to="linkWith({ before: page.next })" class="underline" data-testid="latest-older">{{ $t('medalShare.latest.older') }}</NuxtLink>
    </p>
    <MedalShareDialog :share="sharing" @close="sharing = null" />
  </div>
</template>
