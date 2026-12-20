<?php

namespace App\Event;

use App\RuleCatalog\RuleCatalogDescriber;
use App\RuleCatalog\RuleCatalogDescription;
use App\RuleCatalog\RuleSection;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** The event nature rules in force for a season, for the `rules-catalog` PDF (FEATURE_EVENT_NATURE.md NAT-12). */
#[AsTaggedItem(priority: 33)]
final class EventNatureRulesDescriber implements RuleCatalogDescriber
{
    public const CODE = 'event-natures';

    private const TITLE = 'Nature des événements';
    private const SOURCES = ['sources/api2/src/Event/EventNatureRules.php', 'DOC/specs/FEATURE_EVENT_NATURE.md'];

    public function code(): string
    {
        return self::CODE;
    }

    public function describe(string $season): RuleCatalogDescription
    {
        $rules = EventNatureRules::forSeason($season);

        return new RuleCatalogDescription(
            title: self::TITLE,
            version: $rules->firstSeason === null
                ? sprintf('v%d (toutes les saisons)', $rules->version)
                : sprintf('v%d (depuis la saison %s)', $rules->version, $rules->firstSeason),
            sources: self::SOURCES,
            sections: [
                RuleSection::table(
                    'Natures (dans l\'ordre de priorité)',
                    ['code' => 'Code', 'label' => 'Libellé', 'ranking' => 'Classement des clubs (7.2)', 'french' => 'Championnat de France (RG 12.2)'],
                    array_map(static fn (EventNature $nature): array => [
                        'code' => $nature->value,
                        'label' => $nature->label('fr'),
                        'ranking' => $rules->clubRankingItem($nature) ?? 'aucun point',
                        'french' => RuleSection::yesNo($rules->isFrenchChampionship($nature)),
                    ], $rules->priority),
                ),
                RuleSection::lines('Proposition d\'après les compétitions des journées', [
                    'Une compétition de la section International → ' . EventNature::InternationalOfficial->label('fr') . '.',
                    'Sinon, une des compétitions ' . implode(', ', $rules->frenchChampionshipCompetitions) . ' (playoffs) → ' . EventNature::FrenchChampionship->label('fr') . '.',
                    'Sinon, compétitions finales de catégories : toutes de code ' . $rules->cupCategoryPrefix . '… → ' . EventNature::CupFinal->label('fr')
                        . ' ; sinon deux ou plus → ' . EventNature::FinalMulti->label('fr')
                        . ' ; une seule → ' . EventNature::FinalSingle->label('fr') . '.',
                    'Sinon, compétitions nationales : deux catégories ou plus → ' . EventNature::DayMulti->label('fr')
                        . ' ; une → ' . EventNature::DaySingle->label('fr') . '.',
                    'Sinon → ' . EventNature::Other->label('fr') . '. Un événement sans journée n\'a pas de proposition.',
                    'Un profil 1–2 confirme ou corrige la proposition ; la nature confirmée l\'emporte.',
                    'Une journée prend la nature de ses événements (la première dans l\'ordre de priorité) ; sans événement, la proposition appliquée à sa seule compétition : '
                        . EventNature::DaySingle->label('fr') . ' pour une journée nationale ordinaire.',
                ]),
            ],
        );
    }
}
