<?php

namespace App\ClubRanking\Model;

use App\ClubRanking\Calculator\OrganisedEvent;

/**
 * Documentation of the parameters (JSON) of each calculation type (PAGE_CLASSEMENT_NATIONAL_CLUBS.md § 3.3): name,
 * type, default and allowed values. Served to the scale editor of app4 and used to refuse an unknown parameter,
 * which a calculator would otherwise ignore silently (a typo such as `entente` would have no effect).
 */
final class RuleParamSpecs
{
    private const CATEGORIES = ['name' => 'categories', 'type' => 'list', 'required' => true, 'default' => null, 'example' => ['N1D', 'U15'],
        'description' => 'Codes des catégories de l\'onglet « Catégories » du barème.'];

    /** @return array<string, array{description: string, template: array<string, mixed>, params: list<array<string, mixed>>}> by type */
    public static function all(): array
    {
        return [
            RuleType::TeamOfClub->value => [
                'description' => 'Une unité par équipe de club engagée dans les catégories (7.1.1, 7.1.3).',
                'template' => ['categories' => ['N1D'], 'team_club' => true, 'ententes' => true, 'selections' => false, 'require_played' => true],
                'params' => [
                    self::CATEGORIES,
                    self::flag('team_club', true, 'Le club de l\'équipe reçoit les points. false : seuls les clubs partenaires d\'une entente déclarée les reçoivent.'),
                    self::flag('ententes', true, 'Les clubs partenaires d\'une entente déclarée (onglet Saisies) reçoivent aussi les points. false : pas de bi-club.'),
                    self::flag('selections', false, 'Les équipes de sélection CD / CR rapportent les points à la sélection elle-même. false : aucun point au titre de l\'équipe (I-6).'),
                    self::flag('require_played', true, 'L\'équipe doit avoir disputé au moins un match validé.'),
                ],
            ],
            RuleType::LicenseeInTeam->value => [
                'description' => 'Une unité par (équipe, club) pour chaque club ayant au moins un joueur dans l\'équipe (7.1.2).',
                'template' => ['categories' => ['N1D'], 'presence' => 'played', 'include_team_club' => true, 'selections' => true, 'ententes' => false],
                'params' => [
                    self::CATEGORIES,
                    self::choice('presence', 'played', ['played', 'roster'], '« played » : joueur ayant disputé un match validé. « roster » : joueur inscrit sur la composition suffit. Les entraîneurs ne comptent jamais.'),
                    self::flag('include_team_club', true, 'Le club de l\'équipe reçoit aussi les points pour ses propres licenciés. false : seuls les autres clubs.'),
                    self::choice('teams', 'all', ['all', 'selections'], '« all » : toutes les équipes. « selections » : seulement les sélections départementales / régionales.'),
                    self::flag('selections', true, 'Les équipes de sélection CD / CR comptent. false : sélections exclues (incompatible avec teams = selections).'),
                    self::flag('ententes', false, 'Les équipes ayant une entente déclarée comptent. false : ces équipes sont ignorées.'),
                ],
            ],
            RuleType::Ranking->value => [
                'description' => 'Une unité par équipe classée à une place donnée (7.4).',
                'template' => ['slots' => [['categories' => ['U15'], 'ranking' => 'final', 'place' => 1]], 'beneficiary' => 'team_club', 'ententes' => true],
                'params' => [
                    ['name' => 'slots', 'type' => 'list', 'required' => true, 'default' => null, 'example' => [['categories' => ['U15'], 'ranking' => 'final', 'place' => 1]],
                        'description' => 'Liste de places à récompenser : { "categories": [codes], "ranking": "final" | "regular", "place": 1 }. « regular » : saison régulière, avant play-off.'],
                    self::choice('beneficiary', 'team_club', ['team_club', 'licensee_clubs'], '« team_club » : le club de l\'équipe et les clubs de son entente déclarée ; une sélection ne rapporte rien. « licensee_clubs » : chaque club d\'origine des joueurs de l\'équipe (sélections comprises).'),
                    self::flag('ententes', true, 'Avec beneficiary = team_club : les clubs partenaires d\'une entente déclarée reçoivent aussi les points.'),
                ],
            ],
            RuleType::EventOrganiser->value => [
                'description' => 'Une unité par événement organisé par le club (7.2).',
                'template' => ['nature' => 'day_single'],
                'params' => [self::choice('nature', null, OrganisedEvent::NATURES, 'Nature de l\'événement, confirmée dans la fiche de l\'événement.', required: true)],
            ],
            RuleType::GamedayOfficial->value => [
                'description' => 'Une unité par licencié tenant un rôle sur une journée nationale (7.3.1).',
                'template' => ['fields' => ['delegate', 'chief_referee']],
                'params' => [['name' => 'fields', 'type' => 'list', 'required' => true, 'default' => null, 'values' => ['delegate', 'chief_referee'], 'example' => ['delegate', 'chief_referee'],
                    'description' => 'Champs de la journée lus : « delegate » (délégué / représentant CNA), « chief_referee » (juge arbitre).']],
            ],
            RuleType::CompetitionManager->value => [
                'description' => 'Une unité par licencié responsable d\'au moins une compétition nationale (7.3.2). Aucun paramètre.',
                'template' => [],
                'params' => [],
            ],
            RuleType::RefereeQualification->value => [
                'description' => 'Une unité par licencié ayant une qualification d\'arbitre (7.3.3, 7.3.5 à 7.3.7).',
                'template' => ['qualifications' => [['qualification' => 'Nat', 'level' => 'A']], 'min_national_games' => 0],
                'params' => [
                    ['name' => 'qualifications', 'type' => 'list', 'required' => true, 'default' => null, 'example' => [['qualification' => 'Nat', 'level' => 'A']],
                        'description' => 'Liste de { "qualification": "Int" | "Nat" | "Reg" | "OTM" | "JO", "level": "A" | "B" | "C" | "S" | "*" } ; « * » = tous niveaux.'],
                    ['name' => 'min_national_games', 'type' => 'int', 'required' => false, 'default' => 0, 'description' => 'Matchs validés minimum arbitrés en compétition nationale (0 : aucune condition d\'activité).'],
                ],
            ],
            RuleType::ManualList->value => [
                'description' => 'Lignes saisies à la main dans l\'onglet Saisies (7.1.4, 7.2.5, 7.3.4).',
                'template' => ['unit' => 'club'],
                'params' => [
                    self::choice('unit', null, ['club', 'licensee'], '« club » : une fois par club. « licensee » : une fois par licencié.', required: true),
                    ['name' => 'exclude_rules', 'type' => 'list', 'required' => false, 'default' => [], 'example' => ['7.3.1', '7.3.2'],
                        'description' => 'Codes des rubriques dont les licenciés sont exclus de celle-ci (ex. 7.3.4 hors 7.3.1 et 7.3.2).'],
                ],
            ],
        ];
    }

    /** @return list<string> errors: parameters that the type does not know */
    public static function unknown(Rule $rule): array
    {
        $known = array_column(self::all()[$rule->type->value]['params'], 'name');
        $errors = [];
        foreach (array_diff(array_keys($rule->params), $known) as $name) {
            $errors[] = sprintf('%s : paramètre « %s » inconnu pour %s (attendus : %s).', $rule->code(), $name, $rule->type->value, $known === [] ? 'aucun' : implode(', ', $known));
        }

        return $errors;
    }

    /** @return array<string, mixed> */
    private static function flag(string $name, bool $default, string $description): array
    {
        return ['name' => $name, 'type' => 'bool', 'required' => false, 'default' => $default, 'values' => [true, false], 'description' => $description];
    }

    /**
     * @param list<string> $values
     *
     * @return array<string, mixed>
     */
    private static function choice(string $name, ?string $default, array $values, string $description, bool $required = false): array
    {
        return ['name' => $name, 'type' => 'choice', 'required' => $required, 'default' => $default, 'values' => $values, 'description' => $description];
    }
}
