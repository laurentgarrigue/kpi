<?php

namespace App\PublicSite;

use App\RuleCatalog\RuleCatalogDescriber;
use App\RuleCatalog\RuleCatalogDescription;
use App\RuleCatalog\RuleSection;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** Valeurs de PublicDisplayRules pour l'état PDF `rules-catalog` (PUBLIC_DISPLAY_RULES.md § 5.2, AFF-13). */
#[AsTaggedItem(priority: 5)]
final class PublicDisplayRulesDescriber implements RuleCatalogDescriber
{
    public const CODE = 'public-display';

    private const LABELS = [
        'private' => 'Privé',
        'misc' => 'Divers',
        'multi' => 'Multi-compétition',
        'phased' => 'Tournoi à phases',
        'championship' => 'Championnat',
    ];

    private const STARTED = 'ON';

    public function code(): string
    {
        return self::CODE;
    }

    public function describe(string $season): RuleCatalogDescription
    {
        $conditions = [
            'private' => sprintf('section %d', GroupSections::PRIVATE),
            'misc' => sprintf('section %d, quel que soit le type', GroupSections::MISC),
            'multi' => sprintf('type %s', PublicDisplayRules::MULTI_TYPE),
            'phased' => sprintf('type %s', PublicDisplayRules::PHASED_TYPE),
            'championship' => 'tout autre type (CHPT)',
        ];

        return new RuleCatalogDescription(
            title: 'Affichage public des compétitions',
            version: null,
            sources: ['sources/api2/src/PublicSite/PublicDisplayRules.php', 'DOC/specs/public/PUBLIC_DISPLAY_RULES.md'],
            sections: [
                RuleSection::table('Profil d\'une compétition (le premier qui s\'applique)', ['rank' => 'Ordre', 'profile' => 'Profil', 'condition' => 'Condition'], array_map(
                    static fn (DisplayProfile $profile, int $index): array => [
                        'rank' => $index + 1,
                        'profile' => self::LABELS[$profile->value],
                        'condition' => $conditions[$profile->value],
                    ],
                    DisplayProfile::cases(),
                    array_keys(DisplayProfile::cases()),
                )),
                RuleSection::table('Affichage par profil', [
                    'profile' => 'Profil', 'tabs' => 'Onglets', 'default' => 'Onglet par défaut (en cours / terminée)',
                    'live' => 'Suivre en direct', 'rendezvous' => 'Accueil, calendrier, ICS',
                ], array_map(
                    static fn (DisplayProfile $profile): array => [
                        'profile' => self::LABELS[$profile->value],
                        'tabs' => RuleSection::list(PublicDisplayRules::tabs($profile), 'aucune page (404)'),
                        'default' => sprintf('%s / %s', PublicDisplayRules::defaultTab($profile, self::STARTED) ?? '—', PublicDisplayRules::defaultTab($profile, PublicDisplayRules::FINISHED) ?? '—'),
                        'live' => RuleSection::yesNo(PublicDisplayRules::hasLiveView($profile)),
                        'rendezvous' => RuleSection::yesNo(PublicDisplayRules::hasRendezVous($profile)),
                    ],
                    DisplayProfile::cases(),
                )),
                RuleSection::pairs('Application bord de terrain', [
                    'Groupes listés et ouverts' => sprintf('sections inférieures à %d', GroupSections::PUBLIC_MAX),
                    'Événement suivi en direct' => sprintf('kp_evenement.app = \'%s\'', PublicDisplayRules::APP_EVENT),
                ]),
            ],
        );
    }
}
