<?php

namespace App\ClubRanking\Calculator;

use App\ClubRanking\Data\TeamEntry;
use App\ClubRanking\Model\Alert;
use App\ClubRanking\Model\Category;
use App\ClubRanking\Model\Line;
use App\ClubRanking\Model\Rule;
use App\ClubRanking\Model\RuleType;
use App\ClubRanking\Model\Scale;

/**
 * « Un ou plusieurs licenciés dans une équipe … » (7.1.2): one unit per team and per club having at least one player
 * in it (I-3), selections included (I-6), the club of the team included unless `include_team_club` is false (I-1).
 * With `teams: selections` (annex 2027, « équipe départementale ou régionale »), only the teams of a CD / CR
 * selection count; `selections: false` leaves the selections out, `ententes: true` brings back the teams with a declared
 * entente (N-7, left out by default). A player counts if he played at least one validated game, or with `presence: roster` if he is
 * on the roster; a coach never counts (I-4).
 */
final class LicenseeInTeamCalculator implements RuleCalculator
{
    public const PRESENCE_ROSTER = 'roster';
    public const TEAMS_SELECTIONS = 'selections';
    /** Players of another club from which a team is reported as a possible undeclared entente. */
    private const MIN_PLAYERS_OF_ANOTHER_CLUB = 1;

    public function type(): RuleType
    {
        return RuleType::LicenseeInTeam;
    }

    public function validate(Rule $rule, Scale $scale): array
    {
        $errors = CategoryParam::validate($rule, $scale);
        if ($rule->string('teams', 'all') === self::TEAMS_SELECTIONS && !$rule->bool('selections', true)) {
            $errors[] = sprintf('%s : « teams: selections » (sélections seulement) contredit « selections: false » (sélections exclues).', $rule->code());
        }

        return $errors;
    }

    public function compute(Rule $rule, CalculationContext $context): CalculationResult
    {
        $rosterIsEnough = $rule->string('presence', 'played') === self::PRESENCE_ROSTER;
        $includeTeamClub = $rule->bool('include_team_club', true);
        $selectionsOnly = $rule->string('teams', 'all') === self::TEAMS_SELECTIONS;
        $withSelections = $rule->bool('selections', true);
        $withEntentes = $rule->bool('ententes', false);
        $lines = [];
        $alerts = [];
        foreach (CategoryParam::resolve($rule, $context->scale) as $category) {
            foreach ($context->teamsOf($category) as $teamNumber => $entries) {
                $team = $entries[0];
                $isSelection = $context->data->isSelection($team->clubCode);
                if (($selectionsOnly && !$isSelection) || (!$withSelections && $isSelection)) {
                    continue;
                }
                $declaredEntente = $context->data->ententeClubs($teamNumber) !== [];
                if (!$isSelection && !$declaredEntente) {
                    $alert = $this->undeclaredEntente($team, $category, $context->playersByClub($entries, $rosterIsEnough));
                    if ($alert !== null) {
                        $alerts[] = $alert;
                    }
                }
                if (!$withEntentes && $declaredEntente) {
                    continue;
                }
                foreach ($context->clubsOfPlayers($entries, $rosterIsEnough) as $club) {
                    if (!$includeTeamClub && $club === $team->clubCode) {
                        continue;
                    }
                    $lines[] = new Line($rule->code(), $club, $rule->points, sprintf('Licencié(s) dans l\'équipe %s — %s', $team->label, $category->label), Line::SOURCE_TEAM, $teamNumber . ':' . $category->code);
                }
            }
        }

        return new CalculationResult($lines, $alerts);
    }

    /**
     * An entente is only known when declared (N-7). Several players of another club in a club team look like one
     * that was forgotten: to check by hand. One player alone is more likely a transfer.
     *
     * @param array<string, int> $playersByClub
     */
    private function undeclaredEntente(TeamEntry $team, Category $category, array $playersByClub): ?Alert
    {
        $others = array_filter($playersByClub, static fn (int $players, string $club): bool => $club !== $team->clubCode && $players >= self::MIN_PLAYERS_OF_ANOTHER_CLUB, ARRAY_FILTER_USE_BOTH);
        if ($others === []) {
            return null;
        }

        return new Alert(Alert::MULTI_CLUB_TEAM, sprintf('%s (%s) : joueurs de %s, aucune entente déclarée.', $team->label, $category->code,
            implode(', ', array_map(static fn (string $club, int $players): string => sprintf('%s (%d)', $club, $players), array_keys($others), $others))),
            context: ['team' => $team->teamNumber, 'club' => $team->clubCode, 'clubs' => $others]);
    }
}
