<?php

namespace App\MatchMedals\Share;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;

/**
 * Page « Dernières médailles » (FEATURE_MEDAL_SHARING.md § 9, § 11.2): the attributions published on app3 over one
 * season, latest first, by pages of weekends (a weekday game forms its own week, MedalPeriod). The list stays flat,
 * each attribution with its period: app3 groups it by period, then by competition. About 2,000 attributions per
 * season (study § 6.1): read at once, then filtered and paged here.
 */
final class LatestMedalsReader
{
    public const SCOPES = ['player', 'team', 'referee'];
    public const DEFAULT_PERIODS = 4;

    public function __construct(
        private readonly MedalAttributions $attributions,
        private readonly MedalCatalog $catalog,
    ) {
    }

    /** @return list<string> */
    public function seasons(): array
    {
        return $this->catalog->computedSeasons();
    }

    /**
     * @param string|null $before cursor: only the games before this date (the `next` of the previous page)
     *
     * @return array{items: list<array<string, mixed>>, next: string|null}
     */
    public function latest(string $season, ?string $scope, int $minStars, ?string $before, int $periods): array
    {
        $items = array_values(array_filter(
            $this->attributions->find(MedalSurface::App3, 'mm.match_id IN (SELECT match_id FROM kp_match_insight WHERE season = ?)', [$season]),
            static fn (array $a): bool => ($scope === null || $a['holder']['scope'] === $scope)
                && ($a['medal']['stars'] ?? 0) >= $minStars
                && ($before === null || $a['game']['date'] < $before),
        ));
        $page = [];
        $starts = [];
        foreach ($items as $item) {
            $period = MedalPeriod::of((string) $item['game']['date']);
            if (!isset($starts[$period->start]) && count($starts) === $periods) {
                return ['items' => $page, 'next' => array_key_last($starts)];
            }
            $starts[$period->start] = true;
            $page[] = [...$item, 'period' => $period->toArray()];
        }

        return ['items' => $page, 'next' => null];
    }
}
