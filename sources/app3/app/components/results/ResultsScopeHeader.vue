<script setup lang="ts">
import { joinURL } from 'ufo'

// Header of the event and group views (EVT-02, EVT-08, GRP-02): a navy band (the gathering) with the place and dates,
// the number of competitions in large figures and « Follow live »; a competition header is white and compact. Only the
// event is labelled, with its pictogram, as the band is the same for a group (EVI-02).
const props = defineProps<{
  kind: 'event' | 'group'
  title: string
  subtitle?: string
  logo?: string | null
  /** No live button without an address: an event that is not open in the app (PUBLIC_DISPLAY_RULES.md AFF-12). */
  liveUrl?: string
  competitionCount?: number
}>()
const { legacyBaseUrl } = useRuntimeConfig().public
const logoUrl = computed(() => (props.logo ? joinURL(legacyBaseUrl, 'img', props.logo) : null))
</script>

<template>
  <header class="flex flex-wrap items-end gap-x-7 gap-y-3 rounded-lg bg-navy px-5 pt-5 pb-6 text-white md:px-7" :data-kind="kind" data-testid="scope-header">
    <img v-if="logoUrl" :src="logoUrl" alt="" class="size-16 self-center rounded bg-white object-contain p-1">
    <div class="min-w-0 flex-[1_1_20rem]">
      <p v-if="kind === 'event'" class="mb-2.5 inline-flex items-center gap-1.5 rounded bg-sky/16 py-1 pr-2.5 pl-2 text-[0.8125rem] font-bold tracking-[0.08em] text-sky uppercase" data-testid="scope-kind">
        <EventPictogram class="size-4" />{{ $t('results.eventKind') }}
      </p>
      <h1 class="text-[2.5rem] leading-none text-white md:text-[3.5rem]">{{ title }}</h1>
      <p v-if="subtitle" class="mt-2 text-[1.0625rem] text-white/85">{{ subtitle }}</p>
    </div>
    <p v-if="competitionCount" class="font-display text-[4rem] leading-[0.85] text-sky md:text-right" data-testid="scope-count">
      {{ competitionCount }}<small class="block font-sans text-[0.8125rem] font-semibold leading-snug text-white/85">{{ $t('results.competitionCount', competitionCount) }}</small>
    </p>
    <ResultsLiveButton v-if="liveUrl" :href="liveUrl" class="md:ml-auto" data-testid="scope-live" />
  </header>
</template>
