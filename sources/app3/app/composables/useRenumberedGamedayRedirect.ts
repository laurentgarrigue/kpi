import type { ResultsGame } from '#kpi-layer/utils/results/types'

const MOVED_PERMANENTLY = 301

/**
 * An old gameday link (`?gameday=<id>`) whose gameday was renumbered (GAMEDAY_ID_GENERATOR.md § 5) goes to the
 * current id, other filters kept. Asked only when the id matches no loaded game: a current id costs no request.
 * An id api2 never renumbered is left to the filter (no game).
 */
export async function useRenumberedGamedayRedirect(games: Ref<ResultsGame[] | null | undefined>, enabled: () => boolean) {
  const route = useRoute()
  const api2 = useApi2()
  const requested = Number(route.query.gameday)
  if (!enabled() || !Number.isInteger(requested) || requested <= 0 || !games.value || games.value.some(game => game.d_id === requested)) {
    return
  }

  const current = await api2<{ id: number }>(`/gameday/${requested}/current`).catch(() => null)
  if (current) {
    await navigateTo({ path: route.path, query: { ...route.query, gameday: String(current.id) } }, { redirectCode: MOVED_PERMANENTLY, replace: true })
  }
}
