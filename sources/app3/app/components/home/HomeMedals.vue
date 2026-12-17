<script setup lang="ts">
import { todayInParis } from '~/utils/events'
import { attributionHolder, HOME_STARS, homeWeekendMedals, latestQuery, type LatestPage } from '~/utils/medal-shares'
import { medalName } from '~/utils/medals'

// « Médailles du week-end » (FEATURE_MEDAL_SHARING.md § 9.2, LATEST-07): the rarest medals of the latest weekend
// that has some, hidden when none was awarded over the last 14 days. An api2 error only hides the block.
const { locale } = useI18n()
const localePath = useLocalePath()
const api2 = useApi2()
const { data: page } = await useAsyncData(
  'home-medals',
  () => api2<LatestPage>(latestQuery({ minStars: HOME_STARS, limit: 1 })).catch(() => null),
)
const medals = computed(() => homeWeekendMedals(page.value?.items ?? [], todayInParis(new Date())))
</script>

<template>
  <section v-if="medals.length" aria-labelledby="home-medals-title" class="mt-8" data-testid="home-medals">
    <div class="mb-3.5 flex items-baseline justify-between gap-3">
      <h2 id="home-medals-title" class="text-[1.875rem] leading-none text-kpi-blue-700">{{ $t('home.weekendMedals') }}</h2>
      <NuxtLink :to="localePath('/medals/latest')" class="text-sm underline" data-testid="home-medals-all">{{ $t('home.allMedals') }}</NuxtLink>
    </div>
    <ul class="grid grid-cols-2 gap-x-4 gap-y-5 sm:grid-cols-3">
      <li v-for="item in medals" :key="item.share_token" class="flex flex-col items-center gap-1 text-center" :data-token="item.share_token" data-testid="home-medal">
        <NuxtLink :to="localePath(`/medals/share/${item.share_token}`)" class="group flex flex-col items-center gap-1">
          <MedalShield :item="item.medal" :size="56" />
          <b class="font-sans text-sm leading-tight group-hover:underline">{{ medalName(item.medal, locale).main }}</b>
        </NuxtLink>
        <span class="text-sm leading-tight">{{ attributionHolder(item).name }}</span>
        <small class="text-[0.8125rem] text-muted">{{ item.competition.label }}</small>
      </li>
    </ul>
  </section>
</template>
