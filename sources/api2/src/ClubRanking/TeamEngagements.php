<?php

namespace App\ClubRanking;

use App\ClubRanking\Model\Line;
use App\ClubRanking\Model\RuleType;
use App\ClubRanking\Model\Scale;

/**
 * The engagements (kp_competition_equipe) of the team a line of detail is about, to link the justification to the
 * composition of the team (CNC-38). A team line's source is « team number:category », or « team number:competition »
 * for the rankings (7.4).
 */
final class TeamEngagements
{
    /** @var array<int, list<array{id: int, competition: string}>> team number → engagements */
    private array $byTeam = [];

    /** @param list<array{id: int, competition: string, team: int}> $engagements of the season */
    public function __construct(private readonly Scale $scale, array $engagements)
    {
        foreach ($engagements as $engagement) {
            $this->byTeam[$engagement['team']][] = ['id' => $engagement['id'], 'competition' => $engagement['competition']];
        }
    }

    /** @return list<array{id: int, competition: string}> */
    public function of(Line $line): array
    {
        if ($line->sourceType !== Line::SOURCE_TEAM || !str_contains($line->sourceId, ':')) {
            return [];
        }
        [$team, $scope] = explode(':', $line->sourceId, 2);
        $covers = $this->scope($line->ruleCode, $scope);

        return array_values(array_filter($this->byTeam[(int) $team] ?? [], static fn (array $engagement): bool => $covers($engagement['competition'])));
    }

    /** @return callable(string): bool */
    private function scope(string $ruleCode, string $scope): callable
    {
        if ($this->scale->rule($ruleCode)?->type === RuleType::Ranking) {
            return static fn (string $competition): bool => $competition === $scope;
        }
        $category = $this->scale->category($scope);

        return $category === null ? static fn (): bool => false : $category->covers(...);
    }
}
