/**
 * Game ids were renumbered (MATCH_ID_RENUMBERING.md): a game sheet printed before that carries the old id in its QR
 * code and underneath. api2 answers with the current id, or null when no game ever had this id.
 */
export type CurrentGameIdFetcher = (id: number) => Promise<{ id: number | null }>

/** Where to send the user instead of `id`, or null to stay (current id, unknown id, or lookup failure). */
export async function renumberedGameId(fetchCurrent: CurrentGameIdFetcher, id: number): Promise<number | null> {
  if (!Number.isInteger(id) || id <= 0) return null
  try {
    const { id: current } = await fetchCurrent(id)
    return current !== null && current !== id ? current : null
  } catch {
    return null
  }
}
