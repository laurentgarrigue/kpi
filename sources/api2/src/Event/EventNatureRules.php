<?php

namespace App\Event;

/**
 * Règles de la nature des événements, versionnées par saison (ADR-0004, FEATURE_EVENT_NATURE.md § 3 et § 4) :
 * ordre de priorité, proposition d'après les compétitions, natures qui valent un Championnat de France au sens de
 * RG 12.2 et rubrique du classement national des clubs (art. 7.2).
 *
 * Changer une règle, c'est ajouter une version qui commence à une saison : les saisons antérieures gardent la leur.
 *
 * Tests : tests/Unit/Event/EventNatureRulesTest.php.
 */
final class EventNatureRules
{
    /**
     * @param string|null                 $firstSeason          première saison couverte, null = toutes les saisons antérieures
     * @param list<EventNature>           $priority             ordre de priorité (une journée de plusieurs événements prend la première)
     * @param list<EventNature>           $frenchChampionships  natures qui valent un Championnat de France (RG 12.2)
     * @param list<EventNature>           $finals               natures d'une finale accueillie (annexe 8)
     * @param array<string, string|null>  $clubRankingItems     rubrique 7.2 par code de nature, null = aucun point
     * @param string                      $cupCategoryPrefix    préfixe des codes de catégorie de la Coupe de France
     * @param list<string>                $frenchChampionshipCompetitions compétitions (playoffs) dont la présence fait
     *                                                          proposer la finale des Championnats de France
     */
    private function __construct(
        public readonly int $version,
        public readonly ?string $firstSeason,
        public readonly array $priority,
        public readonly array $frenchChampionships,
        public readonly array $finals,
        private readonly array $clubRankingItems,
        public readonly string $cupCategoryPrefix,
        public readonly array $frenchChampionshipCompetitions,
    ) {
    }

    /** Version en vigueur pour la saison : la dernière qui a commencé, la première avant toute autre. */
    public static function forSeason(string $season): self
    {
        $versions = self::versions();
        $current = $versions[0];
        foreach ($versions as $version) {
            if ($version->firstSeason !== null && (int) $season >= (int) $version->firstSeason) {
                $current = $version;
            }
        }

        return $current;
    }

    /**
     * Nature proposée d'après les compétitions des journées de l'événement (§ 4), null sans compétition.
     *
     * @param list<EventCompetition> $competitions
     */
    public function propose(array $competitions): ?EventNature
    {
        if ($competitions === []) {
            return null;
        }
        foreach ($competitions as $competition) {
            if ($competition->international) {
                return EventNature::InternationalOfficial;
            }
        }

        foreach ($competitions as $competition) {
            if (in_array($competition->code, $this->frenchChampionshipCompetitions, true)) {
                return EventNature::FrenchChampionship;
            }
        }

        $finals = self::distinct(array_map(static fn (EventCompetition $competition): ?string => $competition->finalCategory, $competitions));
        if ($finals !== []) {
            $cupFinals = array_filter($finals, fn (string $category): bool => str_starts_with($category, $this->cupCategoryPrefix));
            if (count($cupFinals) === count($finals)) {
                return EventNature::CupFinal;
            }

            return count($finals) > 1 ? EventNature::FinalMulti : EventNature::FinalSingle;
        }

        $nationals = array_filter($competitions, static fn (EventCompetition $competition): bool => $competition->national);
        $divisions = self::distinct(array_map(static fn (EventCompetition $competition): string => $competition->division ?? $competition->code, $nationals));

        return match (count($divisions)) {
            0 => EventNature::Other,
            1 => EventNature::DaySingle,
            default => EventNature::DayMulti,
        };
    }

    /**
     * Nature d'une journée (N5) : celle de ses événements, la première dans l'ordre de priorité ; sans événement,
     * la proposition appliquée à sa seule compétition (journée nationale ordinaire = DAY_SINGLE).
     *
     * @param list<EventNature> $eventNatures natures effectives des événements de la journée
     */
    public function ofGameday(array $eventNatures, EventCompetition $competition): ?EventNature
    {
        return $this->first($eventNatures) ?? $this->propose([$competition]);
    }

    /**
     * La première nature dans l'ordre de priorité, null pour une liste vide.
     *
     * @param list<EventNature> $natures
     */
    public function first(array $natures): ?EventNature
    {
        foreach ($this->priority as $nature) {
            if (in_array($nature, $natures, true)) {
                return $nature;
            }
        }

        return null;
    }

    /** Une finale accueillie (annexe 8, NAT-11) : finale des Championnats de France, de Coupe ou de championnat. */
    public function isFinal(EventNature $nature): bool
    {
        return in_array($nature, $this->finals, true);
    }

    public function isFrenchChampionship(EventNature $nature): bool
    {
        return in_array($nature, $this->frenchChampionships, true);
    }

    /** Rubrique de l'art. 7.2 (ex. `7.2.3`), null si la nature ne rapporte pas de point. */
    public function clubRankingItem(EventNature $nature): ?string
    {
        return $this->clubRankingItems[$nature->value];
    }

    /**
     * @param list<string|null> $values
     *
     * @return list<string>
     */
    private static function distinct(array $values): array
    {
        return array_values(array_unique(array_filter($values, static fn (?string $value): bool => $value !== null && $value !== '')));
    }

    /** @return list<self> par saison de début croissante */
    private static function versions(): array
    {
        return [self::version1()];
    }

    /**
     * Règlement 2026 : la finale des Championnats de France et celle de la Coupe de France reçoivent le jury des
     * Championnats de France et valent 7.2.2 ; les autres finales nationales gardent le jury de leur niveau (N6) ;
     * un tournoi international non officiel ne rapporte pas de point (N8). La finale des Championnats de France
     * accueille les playoffs (NPOH, NPOF ou NPOD), au moins jusqu'en 2027 (N10).
     */
    private static function version1(): self
    {
        return new self(
            version: 1,
            firstSeason: null,
            priority: EventNature::cases(),
            frenchChampionships: [EventNature::FrenchChampionship, EventNature::CupFinal],
            finals: [EventNature::FrenchChampionship, EventNature::CupFinal, EventNature::FinalMulti, EventNature::FinalSingle],
            clubRankingItems: [
                EventNature::InternationalOfficial->value => '7.2.1',
                EventNature::FrenchChampionship->value => '7.2.2',
                EventNature::CupFinal->value => '7.2.3',
                EventNature::FinalMulti->value => '7.2.2',
                EventNature::FinalSingle->value => '7.2.3',
                EventNature::DayMulti->value => '7.2.4',
                EventNature::DaySingle->value => '7.2.6',
                EventNature::InternationalOther->value => null,
                EventNature::Other->value => null,
            ],
            cupCategoryPrefix: 'CF',
            frenchChampionshipCompetitions: ['NPOH', 'NPOF', 'NPOD'],
        );
    }
}
