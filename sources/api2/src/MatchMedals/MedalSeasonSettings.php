<?php

namespace App\MatchMedals;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Settings of the elements of the catalogue for one season (FEATURE_MATCH_MEDALS.md § 13.9), chosen by profile 1:
 * stars replacing the measured ones, medals withheld in the « Esprit sportif » competitions. One row per element set
 * (kp_medal_season_element); without a row, the measure and the list of the file. Nothing is kept in memory: a
 * FrankenPHP worker serves many requests.
 */
final class MedalSeasonSettings
{
    public const MIN_STARS = 1;
    public const MAX_STARS = 5;
    private const KEYS = ['stars', 'sport_spirit_withheld'];

    /** @param list<string> $fileWithheld medals withheld in a « Esprit sportif » competition when a season says nothing (§ 13.4) */
    public function __construct(
        private readonly Connection $connection,
        private readonly MedalSettings $settings,
        #[Autowire('%match_medals.sport_spirit_withheld%')] private readonly array $fileWithheld = [],
    ) {
    }

    /** @return list<string> */
    public function fileWithheld(): array
    {
        return $this->fileWithheld;
    }

    /** @return array<string, int> stars chosen by the admin for a season, by code */
    public function chosenStars(?string $season): array
    {
        return array_map('intval', array_filter(array_column($this->elements($season), 'stars', 'code'), static fn (mixed $s): bool => $s !== null));
    }

    /** @return list<string> the setting of a season: the list of the file, with the choices of the season */
    public function withheld(string $season): array
    {
        $withheld = $this->fileWithheld;
        foreach ($this->elements($season) as $element) {
            if ($element['sport_spirit_withheld'] !== null) {
                $withheld = (bool) $element['sport_spirit_withheld']
                    ? [...$withheld, $element['code']]
                    : array_diff($withheld, [$element['code']]);
            }
        }

        return array_values(array_unique($withheld));
    }

    /**
     * The list the awards of a season follow: its copy once computed (the list of the file for a season computed before
     * the copy existed), its setting otherwise.
     *
     * @return list<string>
     */
    public function withheldInForce(?string $season): array
    {
        if ($season === null) {
            return $this->fileWithheld;
        }
        $copy = $this->connection->fetchAssociative('SELECT sport_spirit_withheld FROM kp_medal_season WHERE season = ?', [$season]);
        if ($copy === false) {
            return $this->withheld($season);
        }

        return $copy['sport_spirit_withheld'] === null ? $this->fileWithheld : json_decode((string) $copy['sport_spirit_withheld'], true, 512, JSON_THROW_ON_ERROR);
    }

    /** True when the setting of a computed season no longer matches the copy its awards follow. */
    public function withheldDiffers(string $season): bool
    {
        $setting = $this->withheld($season);
        $inForce = $this->withheldInForce($season);
        sort($setting);
        sort($inForce);

        return $setting !== $inForce;
    }

    /**
     * Saves the choices of an element for a season (`null` = back to the measure, or to the file); journalled.
     *
     * @param array<string, mixed> $changes stars (1 to 5 or null), sport_spirit_withheld (bool or null)
     *
     * @throws \InvalidArgumentException on an invalid value: nothing is then saved
     */
    public function saveElement(string $season, string $code, array $changes, string $user): void
    {
        $values = array_intersect_key($changes, array_flip(self::KEYS));
        self::validate($values);
        $before = $this->elements($season)[$code] ?? ['stars' => null, 'sport_spirit_withheld' => null];
        $after = [...array_intersect_key($before, array_flip(self::KEYS)), ...$values];
        if ($after['stars'] === null && $after['sport_spirit_withheld'] === null) {
            $this->connection->delete('kp_medal_season_element', ['season' => $season, 'code' => $code]);
        } else {
            $this->connection->executeStatement(
                'INSERT INTO kp_medal_season_element (season, code, stars, sport_spirit_withheld, updated_at, updated_by) VALUES (?, ?, ?, ?, NOW(), ?)
                ON DUPLICATE KEY UPDATE stars = VALUES(stars), sport_spirit_withheld = VALUES(sport_spirit_withheld), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
                [$season, $code, $after['stars'], $after['sport_spirit_withheld'] === null ? null : (int) $after['sport_spirit_withheld'], mb_substr($user, 0, 20)],
            );
        }
        $this->settings->journalSeason($user, sprintf('Saison %s, %s : %s', $season, $code, json_encode($values, JSON_UNESCAPED_UNICODE)));
    }

    /** @param array<string, mixed> $values */
    private static function validate(array $values): void
    {
        if ($values === []) {
            throw new \InvalidArgumentException('Nothing to change: stars or sport_spirit_withheld expected');
        }
        $stars = $values['stars'] ?? null;
        if ($stars !== null && (!is_int($stars) || $stars < self::MIN_STARS || $stars > self::MAX_STARS)) {
            throw new \InvalidArgumentException(sprintf('Invalid stars: %d to %d, or null', self::MIN_STARS, self::MAX_STARS));
        }
        $withheld = $values['sport_spirit_withheld'] ?? null;
        if ($withheld !== null && !is_bool($withheld)) {
            throw new \InvalidArgumentException('Invalid sport_spirit_withheld: true, false or null');
        }
    }

    /** @return array<string, array{code: string, stars: int|null, sport_spirit_withheld: int|null}> rows of a season, by code */
    private function elements(?string $season): array
    {
        if ($season === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative('SELECT code, stars, sport_spirit_withheld FROM kp_medal_season_element WHERE season = ? ORDER BY code', [$season]);

        return array_column(array_map(static fn (array $r): array => [
            'code' => (string) $r['code'],
            'stars' => $r['stars'] === null ? null : (int) $r['stars'],
            'sport_spirit_withheld' => $r['sport_spirit_withheld'] === null ? null : (int) $r['sport_spirit_withheld'],
        ], $rows), null, 'code');
    }
}
