<?php

namespace App\MatchMedals\Share;

/**
 * Group of the page « Dernières médailles » (FEATURE_MEDAL_SHARING.md § 9.1): a weekend, Saturday to Sunday, or for a
 * weekday game its week, Monday to Friday (« Semaine du … »).
 */
final readonly class MedalPeriod
{
    private const SATURDAY = 6;

    private function __construct(public string $kind, public string $start, public string $end)
    {
    }

    public static function of(string $date): self
    {
        $day = new \DateTimeImmutable($date);
        if ((int) $day->format('N') >= self::SATURDAY) {
            $saturday = $day->modify('saturday this week');

            return new self('weekend', $saturday->format('Y-m-d'), $saturday->modify('+1 day')->format('Y-m-d'));
        }
        $monday = $day->modify('monday this week');

        return new self('week', $monday->format('Y-m-d'), $monday->modify('+4 days')->format('Y-m-d'));
    }

    /** @return array{kind: string, start: string, end: string} */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'start' => $this->start, 'end' => $this->end];
    }
}
