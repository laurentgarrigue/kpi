<?php

namespace App\Eligibility;

use App\RuleCatalog\RuleCatalogDescriber;
use App\RuleCatalog\RuleCatalogDescription;
use App\RuleCatalog\RuleSection;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** The surclassement rule in force for a season, for the `rules-catalog` PDF (FEATURE_SURCLASSEMENTS_CNA.md, FEATURE_RULES_CATALOG_PDF.md § 4). */
#[AsTaggedItem(priority: 55)]
final class SurclassementRulesDescriber implements RuleCatalogDescriber
{
    public const CODE = 'surclassements';

    private const SOURCES = ['sources/api2/src/Eligibility/SurclassementRules.php', 'DOC/specs/FEATURE_SURCLASSEMENTS_CNA.md'];

    public function code(): string
    {
        return self::CODE;
    }

    public function describe(string $season): RuleCatalogDescription
    {
        $fromRequestRule = (int) $season >= (int) SurclassementRules::RULE_FROM_SEASON;

        return new RuleCatalogDescription(
            title: 'Surclassements',
            version: $fromRequestRule
                ? sprintf('demande à la CNA (depuis la saison %s)', SurclassementRules::RULE_FROM_SEASON)
                : sprintf('surclassement déclaré dans PCE (jusqu\'à la saison %d)', (int) SurclassementRules::RULE_FROM_SEASON - 1),
            sources: self::SOURCES,
            sections: $fromRequestRule ? $this->requestRule() : $this->legacyRule(),
        );
    }

    /** @return list<array<string, mixed>> */
    private function requestRule(): array
    {
        return [
            RuleSection::lines('Principe', [
                'Jouer dans une catégorie supérieure à son âge exige une demande auprès de la CNA kayak-polo, validée pour la saison.',
                'Seule une demande à l\'état « validé » compte : une demande en attente ou refusée ne suffit pas.',
                'Date de naissance inconnue dans une compétition concernée : la demande reste exigée.',
            ]),
            RuleSection::table(
                'Demande à la CNA kayak-polo, par compétition',
                ['competition' => 'Compétition', 'ages' => 'Âges qui nécessitent une demande'],
                array_map(
                    static fn (string $code, array $ages): array => ['competition' => $code, 'ages' => self::agesLabel($ages)],
                    array_keys(SurclassementRules::REQUEST_AGES_FROM_2027),
                    SurclassementRules::REQUEST_AGES_FROM_2027,
                ),
            ),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function legacyRule(): array
    {
        return [
            RuleSection::pairs('Surclassement déclaré dans PCE', [
                'Compétitions qui l\'exigent (jusqu\'à la saison 2026)' => RuleSection::list(SurclassementRules::COMPETITIONS_UNTIL_2026),
                'Catégories qui n\'en ont jamais besoin' => RuleSection::list(SurclassementRules::EXEMPT_CATEGORIES_UNTIL_2026),
            ]),
        ];
    }

    /** @param list<int> $ages */
    private static function agesLabel(array $ages): string
    {
        return count($ages) === 1
            ? sprintf('%d ans', $ages[0])
            : sprintf('%s et %d ans', implode(', ', array_slice($ages, 0, -1)), $ages[count($ages) - 1]);
    }
}
