<script setup lang="ts">
import { joinURL } from 'ufo'
import { formatEventDates } from '~/utils/events'
import { NEW_TAB_ATTRS } from '~/utils/links'
import { attributionHolder, cardAlt, sharedTitle, type SharedMedal } from '~/utils/medal-shares'
import { cardUrl, type MedalShareRequest } from '~/utils/medal-share-links'
import { medalExplanation, medalName } from '~/utils/medals'

// Share page of a medal (FEATURE_MEDAL_SHARING.md § 7): where a shared card leads. Server-rendered for the previews
// of the social networks (SHARE-10); not indexed, the pages name people (Q-S2).
const route = useRoute()
const { t, n, locale } = useI18n()
const localePath = useLocalePath()
const language = useLanguageTag()
const { api2BaseUrl, app2BaseUrl, beta } = useRuntimeConfig().public
const token = computed(() => String(route.params.token))

const { data: share } = await useApiResource<SharedMedal>(() => `/medals/shares/${token.value}`)
const medal = computed(() => (share.value?.available ? share.value : null))
const holder = computed(() => (medal.value ? attributionHolder(medal.value) : null))
const name = computed(() => (medal.value ? medalName(medal.value.medal, locale.value) : null))
const date = computed(() => (medal.value ? formatEventDates(medal.value.game.date, medal.value.game.date, language.value) : ''))
const alt = computed(() => (medal.value ? cardAlt(medal.value, locale.value, language.value) : ''))
// « Un bouton Partager repartage la même attribution » (§ 7)
const sharing = ref<MedalShareRequest | null>(null)
const reshare = () => {
  sharing.value = medal.value ? { token: token.value, code: medal.value.medal.code, origin: 'app3' } : null
}
const rarity = computed(() => (medal.value?.medal.stars
  ? t('medals.stars', { n: medal.value.medal.stars, rate: n(medal.value.medal.rate ?? 0, { maximumFractionDigits: 2 }) }, medal.value.medal.stars)
  : ''))
const links = computed(() => {
  const current = medal.value
  if (!current) {
    return []
  }
  const { competition, game } = current
  return [
    { label: t('medalShare.gameSheet'), href: joinURL(app2BaseUrl, 'game', String(game.id)), external: true },
    { label: t('medalShare.competition', { competition: competition.label }), href: localePath(`/competitions/${competition.season}/${competition.code}`) },
    ...(competition.event_id ? [{ label: t('medalShare.event'), href: localePath(`/events/${competition.event_id}`) }] : []),
    ...(current.holder.scope === 'referee' ? [] : [{ label: t('medalShare.team', { team: current.holder.team.name }), href: localePath(`/teams/${current.holder.team.number}`) }]),
    { label: t('medalShare.howMedals'), href: localePath('/medals') },
    { label: t('medalShare.allLatest'), href: localePath('/medals/latest') },
    { label: t('medalShare.installApp'), href: app2BaseUrl, external: true },
  ]
})

useSeoMeta({
  title: () => (medal.value ? sharedTitle(medal.value, locale.value) : t('medalShare.goneTitle')),
  description: () => (medal.value ? `${medal.value.competition.label}, ${date.value} · KPI` : t('medalShare.goneTitle')),
  ogTitle: () => (medal.value ? sharedTitle(medal.value, locale.value) : t('medalShare.goneTitle')),
  ogDescription: () => (medal.value ? `${medal.value.competition.label}, ${date.value} · KPI` : undefined),
  // Without an attribution, the generic image of the site (useSiteSeo) stays.
  ogImage: () => (medal.value ? cardUrl(api2BaseUrl, token.value, 'og', locale.value, 'app3') : undefined),
  ogImageAlt: () => alt.value || undefined,
  ogImageWidth: () => (medal.value ? 1200 : undefined),
  ogImageHeight: () => (medal.value ? 630 : undefined),
  twitterCard: 'summary_large_image',
  robots: sharedPageRobotsDirective(Boolean(beta)),
})
</script>

<template>
  <div class="pb-14">
    <SiteBreadcrumb :items="[{ label: $t('nav.home'), to: localePath('/') }, { label: $t('nav.medals-latest'), to: localePath('/medals/latest') }, { label: name?.main ?? $t('medalShare.goneTitle') }]" />
    <article v-if="medal && name && holder" class="mt-6 grid gap-8 md:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]" data-testid="medal-share">
      <img
        :src="cardUrl(api2BaseUrl, token, 'square', locale, 'app3')"
        :alt="alt"
        width="1080"
        height="1080"
        class="w-full rounded-lg shadow-md"
        data-testid="medal-share-card"
      >
      <div class="space-y-5">
        <header class="flex items-start gap-4">
          <MedalShield :item="medal.medal" :size="72" />
          <div>
            <h1 class="text-[2.5rem] leading-none text-navy dark:text-ink">
              {{ name.main }}<template v-if="name.english"> · {{ name.english }}</template>
            </h1>
            <p v-if="rarity" class="mt-1 text-sm text-muted" data-testid="medal-share-rarity">{{ rarity }}</p>
          </div>
        </header>
        <p class="max-w-[65ch]" data-testid="medal-share-explanation">{{ medalExplanation(medal.medal, locale) }}</p>
        <p class="text-xl font-bold" data-testid="medal-share-holder"><template v-if="holder.number"><span class="text-muted">#{{ holder.number }}</span>{{ ' ' }}</template>{{ holder.name }}<template v-if="holder.team"> · {{ holder.team }}</template></p>
        <dl class="rounded-lg bg-wash p-4" data-testid="medal-share-game">
          <dt class="sr-only">{{ $t('medalShare.game') }}</dt>
          <dd class="text-lg font-semibold">{{ medal.game.team_a.name }} {{ medal.game.score_a ?? '' }} – {{ medal.game.score_b ?? '' }} {{ medal.game.team_b.name }}</dd>
          <dd class="text-sm text-muted">{{ [medal.competition.label, medal.game.phase, date, medal.competition.venue].filter(Boolean).join(' · ') }}</dd>
        </dl>
        <button type="button" class="flex items-center gap-1 rounded bg-navy px-4 py-2 text-white hover:opacity-90" data-testid="medal-share-open" @click="reshare">
          <UIcon name="i-heroicons-share" class="size-5" aria-hidden="true" />{{ $t('medalShare.open') }}
        </button>
        <ul class="space-y-1.5" data-testid="medal-share-links">
          <li v-for="link in links" :key="link.href">
            <a v-if="link.external" :href="link.href" v-bind="NEW_TAB_ATTRS" class="underline">{{ link.label }}<span class="sr-only"> {{ $t('a11y.newTab') }}</span></a>
            <NuxtLink v-else :to="link.href" class="underline">{{ link.label }}</NuxtLink>
          </li>
        </ul>
      </div>
    </article>
    <section v-else class="mt-6 space-y-3" data-testid="medal-share-gone">
      <h1 class="text-[2.5rem] leading-none text-navy dark:text-ink">{{ $t('medalShare.goneTitle') }}</h1>
      <p>{{ $t('medalShare.gone') }}</p>
      <p class="flex flex-wrap gap-4">
        <NuxtLink :to="localePath('/medals')" class="underline">{{ $t('medalShare.howMedals') }}</NuxtLink>
        <NuxtLink :to="localePath('/medals/latest')" class="underline">{{ $t('medalShare.allLatest') }}</NuxtLink>
      </p>
    </section>
    <MedalShareDialog :share="sharing" @close="sharing = null" />
  </div>
</template>
