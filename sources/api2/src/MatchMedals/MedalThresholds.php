<?php

namespace App\MatchMedals;

/**
 * Every threshold of the medal rules (FEATURE_MATCH_MEDALS.md § 5.4), from config/packages/match_medals.yaml.
 * A season keeps a copy of the thresholds it was computed with (kp_medal_season), so this object is rebuilt
 * from that copy with fromArray(); no threshold is written anywhere else.
 */
final readonly class MedalThresholds
{
    /**
     * @param list<string> $permanentCards
     * @param list<string> $sportSpiritCompetitions
     * @param list<string> $untimedCompetitions
     * @param list<string> $excludedCompetitions
     */
    public function __construct(
        public int $bounceBackSeconds,
        public int $comebackDeficit,
        public int $scoringRunGoals,
        public int $lateWindowSeconds,
        public int $fastStartSeconds,
        public int $hatTrickGoals,
        public int $quadrupleGoals,
        public int $bigWinMargin,
        public int $penaltyKillExclusions,
        public int $marathonOvertimes,
        public int $exclusionSeconds,
        public array $permanentCards,
        public int $regularPeriodSeconds,
        public int $extraPeriodSeconds,
        public int $thrillerLeadChanges,
        public int $seesawEqualizers,
        public int $goalFestTopPercent,
        public int $goalFestMinGames,
        public int $chessMatchMaxGoals,
        public int $goalTimingSliceSeconds,
        public int $refereeMinGames,
        public int $scoringRunGoals2,
        public int $scoringRunGoals3,
        public int $bounceBackSeconds2,
        public int $bounceBackSeconds3,
        public int $fastStartSeconds2,
        public int $penaltyKillExclusions2,
        public int $quintupleGoals,
        public int $teamPlayScorers,
        public int $groupMinGames,
        public int $groupWallCleanSheets,
        public array $sportSpiritCompetitions,
        public int $compressedMinEvents,
        public int $compressedMaxGapSeconds,
        public array $untimedCompetitions,
        public array $excludedCompetitions,
    ) {
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        $missing = array_diff(self::names(), array_keys($values));
        if ($missing !== []) {
            throw new \InvalidArgumentException('Missing medal thresholds: '.implode(', ', $missing));
        }
        $args = [];
        foreach (self::names() as $name) {
            $args[$name] = in_array($name, self::LISTS, true) ? array_values(array_map('strval', (array) $values[$name])) : (int) $values[$name];
        }

        return new self(...$args);
    }

    /** Allowed range of every integer threshold: what the admin accepts (FEATURE_MATCH_MEDALS.md § 5.4, MED-67). */
    private const LIMITS = [
        'bounceBackSeconds' => [1, 600], 'comebackDeficit' => [1, 20], 'scoringRunGoals' => [2, 20], 'lateWindowSeconds' => [1, 600],
        'fastStartSeconds' => [1, 600], 'hatTrickGoals' => [2, 20], 'quadrupleGoals' => [3, 30], 'bigWinMargin' => [2, 50], 'penaltyKillExclusions' => [1, 10],
        'marathonOvertimes' => [1, 10], 'exclusionSeconds' => [10, 600], 'regularPeriodSeconds' => [60, 1800], 'extraPeriodSeconds' => [30, 900],
        'thrillerLeadChanges' => [1, 20], 'seesawEqualizers' => [1, 20], 'goalFestTopPercent' => [1, 100], 'goalFestMinGames' => [1, 1000],
        'chessMatchMaxGoals' => [1, 20], 'goalTimingSliceSeconds' => [30, 1200], 'refereeMinGames' => [1, 100],
        'scoringRunGoals2' => [3, 30], 'scoringRunGoals3' => [4, 40], 'bounceBackSeconds2' => [1, 600], 'bounceBackSeconds3' => [1, 600],
        'fastStartSeconds2' => [1, 600], 'penaltyKillExclusions2' => [2, 10], 'quintupleGoals' => [4, 30], 'teamPlayScorers' => [2, 12],
        'groupMinGames' => [1, 50], 'groupWallCleanSheets' => [1, 50], 'compressedMinEvents' => [3, 30], 'compressedMaxGapSeconds' => [1, 120],
    ];
    public const CARD_CODES = ['V', 'J', 'R', 'D'];
    /** Thresholds holding a list of codes rather than an integer. */
    private const LISTS = ['permanentCards', 'sportSpiritCompetitions', 'untimedCompetitions', 'excludedCompetitions'];
    private const COMPETITION_LISTS = ['sportSpiritCompetitions', 'untimedCompetitions', 'excludedCompetitions'];
    private const COMPETITION_CODE = '/^[A-Za-z0-9_-]{1,12}$/';
    /**
     * Tiers of one medal must stay ordered (§ 13.1): each list goes from the first tier to the highest, `<` when a
     * higher tier asks for more (goals, exclusions), `>` when it asks for less (seconds).
     */
    private const LADDERS = [
        ['<', ['scoringRunGoals', 'scoringRunGoals2', 'scoringRunGoals3']],
        ['>', ['bounceBackSeconds', 'bounceBackSeconds2', 'bounceBackSeconds3']],
        ['>', ['fastStartSeconds', 'fastStartSeconds2']],
        ['<', ['penaltyKillExclusions', 'penaltyKillExclusions2']],
        ['<', ['hatTrickGoals', 'quadrupleGoals', 'quintupleGoals']],
    ];

    /** @return array<string, array{int, int}> inclusive range of each integer threshold */
    public static function limits(): array
    {
        return self::LIMITS;
    }

    /**
     * Checks changes coming from the admin and normalises them (integers, cards in the order of CARD_CODES).
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, int|list<string>>
     *
     * @throws \InvalidArgumentException on an unknown name, a value out of range or of the wrong type
     */
    public static function validate(array $changes): array
    {
        $valid = [];
        foreach ($changes as $name => $value) {
            if (in_array($name, self::COMPETITION_LISTS, true)) {
                $codes = is_array($value) ? array_values(array_unique(array_map(static fn (mixed $c): string => trim((string) $c), $value))) : null;
                if ($codes === null || array_filter($codes, static fn (string $c): bool => preg_match(self::COMPETITION_CODE, $c) !== 1) !== []) {
                    throw new \InvalidArgumentException("Invalid $name: competition codes expected");
                }
                $valid[$name] = $codes;
                continue;
            }
            if ($name === 'permanentCards') {
                $cards = is_array($value) ? array_values(array_unique(array_map('strval', $value))) : null;
                if ($cards === null || array_diff($cards, self::CARD_CODES) !== []) {
                    throw new \InvalidArgumentException('Invalid permanentCards');
                }
                $valid[$name] = array_values(array_intersect(self::CARD_CODES, $cards));
                continue;
            }
            if (!isset(self::LIMITS[$name])) {
                throw new \InvalidArgumentException("Unknown threshold $name");
            }
            [$min, $max] = self::LIMITS[$name];
            if (!is_int($value) && !(is_string($value) && preg_match('/^\d+$/', $value) === 1) || (int) $value < $min || (int) $value > $max) {
                throw new \InvalidArgumentException("Invalid $name: expected an integer from $min to $max");
            }
            $valid[$name] = (int) $value;
        }

        return $valid;
    }

    /**
     * Checks that the tiers of each medal stay ordered in a complete set of thresholds (§ 13.1, MED-88).
     *
     * @param array<string, mixed> $thresholds
     *
     * @throws \InvalidArgumentException naming the first ladder out of order
     */
    public static function assertOrdered(array $thresholds): void
    {
        foreach (self::LADDERS as [$order, $names]) {
            for ($i = 1, $n = count($names); $i < $n; ++$i) {
                [$low, $high] = [(int) $thresholds[$names[$i - 1]], (int) $thresholds[$names[$i]]];
                if ($order === '<' ? $low >= $high : $low <= $high) {
                    throw new \InvalidArgumentException(sprintf('Invalid %s: must be %s %s', $names[$i], $order === '<' ? 'greater than' : 'less than', $names[$i - 1]));
                }
            }
        }
    }

    /** @return array<string, int|list<string>> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @return list<string> */
    private static function names(): array
    {
        return array_map(static fn (\ReflectionParameter $p): string => $p->getName(), (new \ReflectionMethod(self::class, '__construct'))->getParameters());
    }
}
