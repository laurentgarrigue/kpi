<?php

namespace App\MatchMedals;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Model\AwardScope;
use App\MatchMedals\Stats\GoalFest;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Rarity stars of a season (FEATURE_MATCH_MEDALS.md § 13.6): the games of the three previous seasons (national
 * competitions) are computed again IN MEMORY with the thresholds of the season, and each medal or label gets the
 * share of the possible awards that received it. Nothing is written for the seasons measured.
 */
final class MedalRarity
{
    public const SEASONS_MEASURED = 3;
    /** Lowest rate (%) of each number of stars, from the most common medal down; below the last one: 5 stars. */
    private const SCALE = [1 => 25.0, 2 => 8.0, 3 => 2.5, 4 => 0.8];
    private const RAREST = 5;
    private const RESET_EVERY = 100;

    public function __construct(
        private readonly MatchMedalRepository $repository,
        private readonly MatchMedalCalculator $calculator,
        private readonly MedalCatalog $catalog,
        #[Autowire(service: 'services_resetter')] private readonly ResetInterface $servicesResetter,
    ) {
    }

    /** Number of stars of a rate in % (§ 13.6). */
    public static function stars(float $rate): int
    {
        foreach (self::SCALE as $stars => $lowest) {
            if ($rate >= $lowest) {
                return $stars;
            }
        }

        return self::RAREST;
    }

    /**
     * @param list<string> $retired             codes no longer computed
     * @param list<string> $sportSpiritWithheld the « Esprit sportif » list of the season computed (§ 13.9)
     *
     * @return array{source: string|null, stars: array<string, array{stars: int, rate: float}>}
     */
    public function measure(string $season, MedalThresholds $thresholds, array $retired, array $sportSpiritWithheld): array
    {
        $seasons = array_map(static fn (int $offset): string => (string) ((int) $season - $offset), range(self::SEASONS_MEASURED, 1));
        $sample = new RaritySample();
        $measured = [];
        $count = 0;
        foreach ($this->repository->nationalGameIds($seasons) as $gameId => $gameSeason) {
            $loaded = $this->repository->loadGame($gameId);
            if ($loaded !== null) {
                $result = $this->calculator->compute($loaded['game'], $thresholds, $retired, $sportSpiritWithheld);
                if ($result->timeline->isEligible()) {
                    $sample->add($result, $this->calculator->withheldIn($loaded['game']->competition, $thresholds, $sportSpiritWithheld));
                    $measured[$gameSeason] = true;
                }
            }
            if (++$count % self::RESET_EVERY === 0) {
                $this->servicesResetter->reset();
            }
        }
        ksort($measured);
        $first = array_key_first($measured);
        $last = array_key_last($measured);

        return [
            'source' => $first === null ? null : ($first === $last ? (string) $first : $first.'–'.$last),
            'stars' => $this->rates($sample),
        ];
    }

    /** @return array<string, array{stars: int, rate: float}> */
    private function rates(RaritySample $sample): array
    {
        $stars = [];
        foreach ($this->catalog->all() as $row) {
            if (!in_array($row['type'], ['medal', 'label'], true) || $row['code'] === GoalFest::CODE) {
                continue;
            }
            $rate = $sample->rate($row['code'], $row['type'] === 'label' ? AwardScope::Game : (str_contains((string) $row['scopes'], 'R') ? AwardScope::Referee : AwardScope::Team), $row['data_level'] === 'T');
            if ($rate !== null) {
                $stars[$row['code']] = ['stars' => self::stars($rate), 'rate' => round($rate, 2)];
            }
        }

        return $stars;
    }
}
