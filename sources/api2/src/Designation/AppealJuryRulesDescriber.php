<?php

namespace App\Designation;

use App\RuleCatalog\RuleCatalogDescriber;
use App\RuleCatalog\RuleCatalogDescription;
use App\RuleCatalog\RuleSection;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** The appeal jury composition in force for a season, for the `rules-catalog` PDF (FEATURE_EVENT_NATURE.md NAT-12). */
#[AsTaggedItem(priority: 32)]
final class AppealJuryRulesDescriber implements RuleCatalogDescriber
{
    public const CODE = 'appeal-jury';

    private const TITLE = 'Composition du jury d\'appel (RG 12.2)';
    private const SOURCES = ['sources/api2/src/Designation/AppealJuryRules.php', 'DOC/specs/FEATURE_EVENT_NATURE.md'];
    private const LEVEL_TITLES = [
        AppealJuryRules::FRENCH_CHAMPIONSHIP => 'Championnats de France',
        AppealJuryRules::NATIONAL => 'Niveau national et interrégional',
        AppealJuryRules::REGIONAL => 'Niveau régional',
    ];

    public function code(): string
    {
        return self::CODE;
    }

    public function describe(string $season): RuleCatalogDescription
    {
        $rules = AppealJuryRules::forSeason($season);
        $sections = [];
        foreach (AppealJuryRules::levels() as $level) {
            $sections[] = RuleSection::table(
                self::LEVEL_TITLES[$level],
                ['seat' => 'Membre', 'president' => 'Président du jury', 'double' => 'Voix double en cas de blocage'],
                array_map(static fn (AppealJurySeat $seat): array => [
                    'seat' => $seat->labelFr,
                    'president' => RuleSection::yesNo($seat->president),
                    'double' => RuleSection::yesNo($seat->doubleVote),
                ], $rules->seats($level)),
            );
        }
        $sections[] = RuleSection::lines('Principes', $rules->principles);

        return new RuleCatalogDescription(
            title: self::TITLE,
            version: $rules->firstSeason === null
                ? sprintf('v%d (toutes les saisons)', $rules->version)
                : sprintf('v%d (depuis la saison %s)', $rules->version, $rules->firstSeason),
            sources: self::SOURCES,
            sections: $sections,
        );
    }
}
