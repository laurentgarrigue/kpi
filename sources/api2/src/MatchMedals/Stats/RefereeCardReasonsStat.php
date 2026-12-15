<?php

namespace App\MatchMedals\Stats;

/** Motifs des cartons · Card Reasons: cards of the games officiated by recorded reason, with the share recorded. */
final class RefereeCardReasonsStat extends AbstractRefereeStat
{
    /** Default reason of the scoring console, « Autre / Non précisé » */
    private const UNSPECIFIED = 'unknown';
    /** Key of the cards recorded without any reason */
    private const NONE = 'none';

    public function code(): string
    {
        return 'referee_card_reasons';
    }

    public function columns(): array
    {
        return [['key' => 'games', 'type' => 'integer'], ['key' => 'recorded', 'type' => 'percent']];
    }

    public function compute(MedalStatQuery $q): array
    {
        $cardsOf = fn (array $games): array => array_merge(...array_map(fn (array $g): array => self::cardsOf($q, $g['id']), array_values($games)));
        $all = $cardsOf(self::refereedGames($q));
        $breakdown = array_count_values(array_map(static fn (array $c): string => ($c['motif'] ?? '') === '' ? self::NONE : (string) $c['motif'], $all));
        // precise reasons first, the most frequent first, then by code; « no reason » and « unspecified » last
        $imprecise = static fn (string $code): bool => in_array($code, [self::NONE, self::UNSPECIFIED], true);
        uksort($breakdown, static fn (string $a, string $b): int => [$imprecise($a), $breakdown[$b], $a] <=> [$imprecise($b), $breakdown[$a], $b]);

        return [
            'rows' => $this->refereeRows($q, static function (array $officiated) use ($cardsOf): array {
                $cards = $cardsOf(array_column($officiated, 'game'));

                return ['reasons' => array_count_values(array_filter(array_column($cards, 'motif'))), 'recorded' => self::recorded($cards)];
            }),
            'summary' => [
                'reasons' => array_map(static fn (string $code, int $n): array => ['code' => $code, 'cards' => $n, 'percent' => self::percent($n, count($all))], array_keys($breakdown), $breakdown),
                'recorded' => self::recorded($all),
                'cards' => count($all),
            ],
        ];
    }

    /** Share of the cards whose reason is precise: neither empty nor « Autre / Non précisé » (§ 13.17). */
    private static function recorded(array $cards): ?int
    {
        return self::percent(count(array_filter($cards, static fn (array $c): bool => !in_array($c['motif'] ?? '', ['', self::UNSPECIFIED], true))), count($cards));
    }
}
