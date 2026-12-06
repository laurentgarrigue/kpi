<?php

namespace App\Designation;

/**
 * Composition du jury d'appel (RG 12.2), versionnée par saison (ADR-0004, FEATURE_EVENT_NATURE.md § 5 lot 2) :
 * quatre places aux Championnats de France, trois sinon (niveau national et interrégional, ou régional, selon la
 * compétition de la journée).
 *
 * Changer la composition, c'est ajouter une version qui commence à une saison : les saisons antérieures gardent la leur.
 *
 * Tests : tests/Unit/Designation/AppealJuryRulesTest.php.
 */
final class AppealJuryRules
{
    public const FRENCH_CHAMPIONSHIP = 'FRENCH_CHAMPIONSHIP';
    public const NATIONAL = 'NATIONAL';
    public const REGIONAL = 'REGIONAL';

    /**
     * @param string|null                             $firstSeason  première saison couverte, null = toutes les saisons antérieures
     * @param array<string, list<AppealJurySeat>>     $compositions places par niveau (constantes de la classe)
     * @param list<string>                            $principles   règles communes (indépendance, remplacement)
     */
    private function __construct(
        public readonly int $version,
        public readonly ?string $firstSeason,
        private readonly array $compositions,
        public readonly array $principles,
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

    /** Niveau du jury : Championnats de France d'abord, sinon d'après la compétition (N7). */
    public static function levelOf(bool $frenchChampionship, bool $nationalCompetition): string
    {
        return $frenchChampionship ? self::FRENCH_CHAMPIONSHIP : ($nationalCompetition ? self::NATIONAL : self::REGIONAL);
    }

    /** @return list<AppealJurySeat> places dans l'ordre de la feuille d'instances, président en premier */
    public function seats(string $level): array
    {
        return $this->compositions[$level] ?? throw new \InvalidArgumentException(sprintf('Unknown appeal jury level "%s".', $level));
    }

    /** @return list<string> */
    public static function levels(): array
    {
        return [self::FRENCH_CHAMPIONSHIP, self::NATIONAL, self::REGIONAL];
    }

    /** @return list<self> par saison de début croissante */
    private static function versions(): array
    {
        return [self::version1()];
    }

    /** RG 12.2 en vigueur en 2026. */
    private static function version1(): self
    {
        $ordinary = static fn (string $commissionFr, string $commissionEn): array => [
            new AppealJurySeat('ACTIVITY_COMMISSION', sprintf('Président de la %s ou son représentant', $commissionFr), sprintf('President of the %s or representative', $commissionEn), president: true),
            new AppealJurySeat('ORGANISER', 'Responsable de l\'organisation ou son représentant (non compétiteur)', 'Head of the organisation or representative (not a competitor)'),
            new AppealJurySeat('COMPETITORS', 'Représentant des chefs d\'équipe, entraîneurs ou compétiteurs', 'Representative of team leaders, coaches or competitors'),
        ];

        return new self(
            version: 1,
            firstSeason: null,
            compositions: [
                self::FRENCH_CHAMPIONSHIP => [
                    new AppealJurySeat('EXECUTIVE_BOARD', 'Membre du Bureau exécutif ou son représentant', 'Executive Board member or representative', president: true, doubleVote: true),
                    new AppealJurySeat('HOST_REGION', 'Président du comité régional d\'accueil ou son représentant', 'President of the host regional committee or representative'),
                    new AppealJurySeat('FEDERAL_COUNCIL', 'Membre du Conseil fédéral ou son représentant nommé par le Président du Conseil fédéral', 'Federal Council member or representative appointed by its President'),
                    new AppealJurySeat('NATIONAL_COMMISSION', 'Président de la Commission nationale d\'activité ou son représentant', 'President of the National activity commission or representative'),
                ],
                self::NATIONAL => $ordinary('Commission nationale d\'activité', 'National activity commission'),
                self::REGIONAL => $ordinary('Commission régionale de l\'activité', 'Regional activity commission'),
            ],
            principles: [
                'Aux Championnats de France, le jury d\'appel est séparé du comité de compétition.',
                'Les membres statuent en toute indépendance et impartialité ; un membre impliqué dans le dossier est remplacé.',
            ],
        );
    }
}
