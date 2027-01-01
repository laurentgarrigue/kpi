<script setup lang="ts">
/**
 * Video overlay — the single, parameterized page that replaces the ~20 legacy PHP
 * incrustations and app_live (PAGE_INCRUSTATION.md).
 *
 * Autonomous by design (spec §2): everything comes from the URL and from the server, no
 * interaction is possible or expected — it is meant to be a browser source in OBS.
 * It boots on GET /program + /state, then follows Mercure, and interpolates the clocks
 * locally so it keeps ticking even during a network blackout.
 *
 * URL contract (§4):
 *   /live/overlay?event=236&pitch=2&token=…&blocks=score,clock,shotclock&skin=inter|club
 *                &style=…&variant=live|events|static|hd&bg=transparent|magenta|#rrggbb
 *                &lang=fr|en&debug
 *
 * Without `event`, `pitch` names a **direct channel** (FEATURE_DIRECT_OVERLAY.md): no token, the page shows the
 * match that the scoring console put on air — /live/overlay?pitch=corbeil-essonnes-1
 *
 * `token` is the **display token** (scoped to the event/pitch, expiring, revocable): it
 * authorizes the public read routes and yields the Mercure subscriber JWT. It is set once
 * in the OBS source URL — see PAGE_INCRUSTATION.md §11bis.
 */
definePageMeta({ layout: false })

const route = useRoute()
const config = useRuntimeConfig()

// ─── URL options (§4) ───
const source = overlaySource(route.query)
const { program, state, status } = useOverlayProgram(source, config.public.api2BaseUrl)

const settings = computed(() => program.value?.settings ?? null)

// Every option: the URL wins, then the settings of TV → Incrustations, then the default.
const blocks = computed(() => overlayBlocks(route.query, source.kind, settings.value?.blocks))
const has = (block: string) => blocks.value.includes(block)
/** Score-banner format: `club` (full names) or `inter` (3-letter nations), from `skin`. */
const teamFormat = computed(() => overlayTeamFormat(overlaySkin(route.query, source.kind, settings.value?.teamFormat)))
const variant = computed(() => String(route.query.variant ?? 'live'))
const debug = computed(() => route.query.debug !== undefined)
/** Fixed labels follow `lang` (§4, default fr): overtimes read PRL{n} in French, OVT{n} in English. */
const OVERTIME_PREFIX: Record<string, string> = { fr: 'PRL', en: 'OVT' }
const overtimePrefix = computed(() => OVERTIME_PREFIX[String(route.query.lang ?? settings.value?.lang ?? 'fr')] ?? OVERTIME_PREFIX.fr)
/** Period as shown to viewers (M1/M2 → P1/P2, P{n} → PRL{n}/OVT{n}); storage codes never shown. */
const showPeriod = (period: string) => periodDisplayCode(period, overtimePrefix.value)

// Background: URL wins over the event/pitch setting (a director may need to override on
// the spot); 'transparent' relies on OBS' alpha, anything else is a chroma-key fill.
const background = computed(() => {
  const value = String(route.query.bg ?? settings.value?.background ?? 'transparent')
  return value === 'transparent' ? 'transparent' : value
})

const clocks = useInterpolatedClocks(() => state.value?.clocks ?? [])
const penaltiesA = clocks.penaltiesOf('A')
const penaltiesB = clocks.penaltiesOf('B')

const current = computed(() => program.value?.current ?? null)
const next = computed(() => program.value?.next ?? null)

// ─── Display sequence (§7): what the screen shows right now ───
// Driven by SERVER facts (period end, status END, new program) plus the configured delay,
// never by a local clock alone — so two overlays of the same pitch stay identical.
type Phase = 'idle' | 'match' | 'halftime' | 'final' | 'next'
const phase = ref<Phase>('idle')
let phaseTimer: ReturnType<typeof setTimeout> | null = null

const setPhase = (value: Phase, afterMs = 0) => {
  if (phaseTimer) clearTimeout(phaseTimer)
  if (afterMs <= 0) {
    phase.value = value
    return
  }
  phaseTimer = setTimeout(() => { phase.value = value }, afterMs)
}
onUnmounted(() => { if (phaseTimer) clearTimeout(phaseTimer) })

// ─── Stage fitting: 1920×1080 scaled to the browser source (see utils/overlayStage) ───
const scale = ref(1)
const fitStage = () => { scale.value = stageScale(window.innerWidth, window.innerHeight) }
onMounted(() => {
  fitStage()
  window.addEventListener('resize', fitStage)
})
onUnmounted(() => window.removeEventListener('resize', fitStage))

watch(() => [current.value?.statut, state.value?.statut, clocks.breakClock.value], () => {
  const matchStatus = state.value?.statut ?? current.value?.statut
  const s = settings.value
  if (!s || !current.value) {
    setPhase('idle')
    return
  }
  if (matchStatus === 'END') {
    // Final score, then the presentation of the next match.
    setPhase('final', s.finalScoreDelay * 1000)
    if (next.value) {
      const wait = (s.finalScoreDelay + s.finalScoreDuration + s.nextGameDelay) * 1000
      phaseTimer = setTimeout(() => { phase.value = 'next' }, wait)
    }
    return
  }
  if (clocks.breakClock.value) {
    // A break is running: show the score of the period that just ended.
    setPhase('halftime', s.halftimeScoreDelay * 1000)
    return
  }
  setPhase(matchStatus === 'ON' ? 'match' : 'next')
}, { immediate: true })

// Team labels follow the banner format (§8): full club names, or 3-letter nations.
const teamA = computed(() => overlayTeamLabel(current.value?.equipeA ?? null, teamFormat.value))
const teamB = computed(() => overlayTeamLabel(current.value?.equipeB ?? null, teamFormat.value))

// Team logos (§8): a file that fails to load counts as no logo, never a broken image on air.
const brokenLogos = ref(new Set<string>())
const logoUrl = (path: string | null | undefined) => {
  const url = path ? `${config.public.legacyBaseUrl}/img/${path}` : null
  return url && !brokenLogos.value.has(url) ? url : null
}
const logoA = computed(() => logoUrl(current.value?.logoA))
const logoB = computed(() => logoUrl(current.value?.logoB))
/** One logo is enough to reserve both slots: the two halves stay alike. */
const hasLogos = computed(() => logoA.value !== null || logoB.value !== null)

const periodLabel = computed(() => showPeriod(state.value?.periode ?? ''))
/** Bottom-left caption, "Category - Phase" as in the legacy overlays. */
const categoryLine = computed(() => overlayCategoryLine(current.value?.categorie ?? null, current.value?.phase ?? null))

/** The banner is on air from kick-off to the end of the final-score display. */
const scoreOnAir = computed(() => phase.value === 'match' || phase.value === 'halftime' || phase.value === 'final')
/** Second line under the banner: period + game clock + shot clock (only those requested). */
const showClockBar = computed(() => scoreOnAir.value && (has('clock') || has('shotclock')))

// Facts (last goals/cards, `fact` block) are deliberately NOT rendered for now: the list was
// too big and heavy for an overlay; its layout is to be redesigned (lot 4, PAGE_INCRUSTATION §8).

const CARD_COLOUR: Record<string, string> = {
  V: '#22c55e', J: '#eab308', R: '#dc2626', D: '#000000'
}
</script>

<template>
  <div class="overlay-root" :style="{ background }">
    <!-- 1920×1080 stage, scaled to the browser source: the overlay is authored once at
         broadcast resolution and adapts if OBS captures at another size. -->
    <div class="overlay-stage" :style="{ '--stage-scale': scale }">
      <!-- Top centre: score banner, then period / clock / shot clock underneath -->
      <div class="top">
        <div v-if="has('score') && scoreOnAir" class="score-band" :class="`format-${teamFormat}`">
          <div class="side side-a">
            <span class="team team-a">{{ teamA }}</span>
            <span v-if="hasLogos" class="logo">
              <img v-if="logoA" :src="logoA" alt="" @error="brokenLogos.add(logoA)">
            </span>
            <span class="points">{{ state?.scoreA ?? 0 }}</span>
          </div>
          <span class="dash">-</span>
          <div class="side side-b">
            <span class="points">{{ state?.scoreB ?? 0 }}</span>
            <span v-if="hasLogos" class="logo">
              <img v-if="logoB" :src="logoB" alt="" @error="brokenLogos.add(logoB)">
            </span>
            <span class="team team-b">{{ teamB }}</span>
          </div>
        </div>

        <div v-if="showClockBar" class="clock-bar">
          <template v-if="phase === 'match'">
            <span v-if="periodLabel" class="period">{{ periodLabel }}</span>
            <span v-if="has('clock')" class="clock" :class="{ running: clocks.gameRunning.value }">
              {{ clocks.gameClock.value ?? '--:--' }}
            </span>
            <span v-if="has('shotclock')" class="shotclock">{{ clocks.shotClock.value ?? '--' }}</span>
          </template>
          <span v-else-if="phase === 'halftime'" class="phase-label">{{ periodLabel }}</span>
          <span v-else class="phase-label">FINAL</span>
        </div>

        <!-- Penalties, each team under its own side of the banner -->
        <div v-if="has('penalty') && phase === 'match'" class="penalties">
          <div class="pen-side left">
            <span
              v-for="p in penaltiesA"
              :key="'a' + p.slot"
              class="pen"
              :style="{ background: CARD_COLOUR[p.cardCode ?? 'V'] }"
            >{{ p.remaining }}</span>
          </div>
          <div class="pen-side right">
            <span
              v-for="p in penaltiesB"
              :key="'b' + p.slot"
              class="pen"
              :style="{ background: CARD_COLOUR[p.cardCode ?? 'V'] }"
            >{{ p.remaining }}</span>
          </div>
        </div>
      </div>

      <!-- Bottom left: category + phase -->
      <div v-if="categoryLine && scoreOnAir" class="category-line">{{ categoryLine }}</div>

      <!-- Next match presentation -->
      <div v-if="has('next') && phase === 'next' && next" class="next-game">
        <div class="next-title">MATCH {{ next.numero }} · {{ next.heure }}<template v-if="next.categorie"> · {{ next.categorie }}</template></div>
        <div class="next-teams">{{ next.equipeA }} <span class="sep">vs</span> {{ next.equipeB }}</div>
      </div>

      <!-- Token refused: a silent empty overlay would look like a data problem -->
      <div v-if="status === 'denied'" class="denied">
        Jeton d'affichage invalide, expiré ou révoqué
      </div>

      <!-- Diagnostics — never in production, only with ?debug -->
      <div v-if="debug" class="debug">
        <template v-if="source.kind === 'event'">event={{ source.event }} pitch={{ source.pitch }}</template>
        <template v-else>channel={{ source.channel }}</template> · sse={{ status }} · phase={{ phase }} ·
        match={{ current?.id ?? '—' }} tick={{ state?.tick ?? '—' }} · format={{ teamFormat }} variant={{ variant }}
      </div>
    </div>
  </div>
</template>

<style scoped>
/* The overlay is authored at 1920×1080 and scaled by the viewport, so a browser source
   captured at another resolution keeps the exact same composition.
   Look inspired by the legacy live/score.php: light banner with blue team names, dark
   clock bar underneath. Colours are tokens so a future style (§10) only overrides them. */
.overlay-root {
  position: fixed;
  inset: 0;
  overflow: hidden;
}
.overlay-stage {
  --ov-band-bg: linear-gradient(180deg, #eef6fd 0%, #d6e8f8 100%);
  --ov-band-border: #4a7fd0;
  --ov-team: #3d8fd6;
  --ov-score: #12304f;
  --ov-bar-bg: linear-gradient(180deg, #1d4566 0%, #0d2338 100%);
  --ov-bar-text: #4fa3e6;
  --ov-running: #7cc7ff;
  position: absolute;
  top: 50%;
  left: 50%;
  width: 1920px;
  height: 1080px;
  transform: translate(-50%, -50%) scale(var(--stage-scale, 1));
  font-family: 'Helvetica Neue', Helvetica, Arial, 'Liberation Sans', system-ui, sans-serif;
  font-variant-numeric: tabular-nums;
  font-weight: 700;
}

.top {
  position: absolute;
  top: 66px;
  left: 0;
  right: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
}

/* Two equal halves, as wide as the longest one: the dash stays on the screen axis. */
.score-band {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  gap: 14px;
  padding: 10px 26px;
  background: var(--ov-band-bg);
  border: 3px solid var(--ov-band-border);
  border-radius: 16px;
  box-shadow: 0 3px 10px rgba(0, 0, 0, .35);
  font-size: 38px;
  line-height: 1.15;
  white-space: nowrap;
}
/* Name and points packed against the dash: same gap between them with 1 or 2 digits. */
.side { display: flex; align-items: center; gap: 22px; }
.side-a { justify-content: flex-end; }
.team { color: var(--ov-team); }
.format-inter .team { letter-spacing: .02em; }
.format-club .team { max-width: 560px; overflow: hidden; text-overflow: ellipsis; }
/* Fixed square as tall as the text line: a wide or tall logo never changes the banner. */
.logo { flex: none; width: 46px; height: 46px; }
.logo img { display: block; width: 100%; height: 100%; object-fit: contain; }
.points, .dash { color: var(--ov-score); font-size: 40px; }
.sep { margin: 0 14px; }

/* Dark bar tucked under the banner (legacy: chrono + period). */
.clock-bar {
  display: flex;
  align-items: center;
  gap: 34px;
  min-width: 220px;
  justify-content: center;
  padding: 6px 24px 8px;
  background: var(--ov-bar-bg);
  border-radius: 0 0 10px 10px;
  box-shadow: 0 3px 8px rgba(0, 0, 0, .35);
  color: var(--ov-bar-text);
  font-size: 34px;
  line-height: 1.1;
}
.clock.running { color: var(--ov-running); }
.shotclock { color: #fbbf24; min-width: 44px; text-align: center; }
.phase-label { letter-spacing: .12em; }

.penalties {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 24px;
  width: 720px;
  margin-top: 10px;
}
.pen-side { display: flex; gap: 8px; }
.pen-side.left { justify-content: flex-end; }
.pen-side.right { justify-content: flex-start; }
.pen {
  min-width: 48px;
  padding: 2px 10px;
  border-radius: 6px;
  color: #fff;
  font-size: 26px;
  text-align: center;
  text-shadow: 0 1px 3px rgba(0, 0, 0, .6);
}

.category-line {
  position: absolute;
  left: 52px;
  bottom: 52px;
  padding: 8px 18px;
  background: var(--ov-band-bg);
  border: 2px solid var(--ov-band-border);
  border-radius: 6px;
  color: var(--ov-team);
  font-size: 22px;
  font-style: italic;
}

.next-game {
  position: absolute;
  left: 50%;
  bottom: 120px;
  transform: translateX(-50%);
  text-align: center;
  padding: 24px 48px;
  background: rgba(10, 12, 20, .82);
  border-radius: 14px;
  color: #fff;
}
.next-title { font-size: 30px; letter-spacing: .18em; opacity: .8; }
.next-teams { font-size: 54px; font-weight: 800; margin-top: 10px; }
.next-teams .sep { opacity: .45; }

.denied {
  position: absolute;
  top: 40px;
  left: 50%;
  transform: translateX(-50%);
  font-size: 28px;
  color: #fff;
  background: rgba(153, 27, 27, .9);
  padding: 12px 24px;
  border-radius: 8px;
}
.debug {
  position: absolute;
  top: 12px;
  left: 12px;
  font-size: 18px;
  font-weight: 400;
  font-family: ui-monospace, monospace;
  color: #fff;
  background: rgba(0, 0, 0, .7);
  padding: 6px 10px;
  border-radius: 6px;
}
</style>
