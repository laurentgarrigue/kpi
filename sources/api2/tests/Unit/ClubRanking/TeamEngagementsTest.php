<?php

namespace App\Tests\Unit\ClubRanking;

use App\ClubRanking\Model\Category;
use App\ClubRanking\Model\Line;
use App\ClubRanking\Model\Rule;
use App\ClubRanking\Model\RuleType;
use App\ClubRanking\Model\Scale;
use App\ClubRanking\TeamEngagements;
use PHPUnit\Framework\TestCase;

/** CNC-38: the engagements of the team a line of detail is about, to link to their composition. */
final class TeamEngagementsTest extends TestCase
{
    private static function engagements(): TeamEngagements
    {
        $scale = new Scale('2026', [
            new Rule('7.1', 1, 'Équipe', 'Équipe', 20, RuleType::TeamOfClub),
            new Rule('7.4', 1, 'Champion', 'Champion', 40, RuleType::Ranking),
        ], [new Category('U18', 'U18', ['N18*'], 'N18')]);

        return new TeamEngagements($scale, [
            ['id' => 11, 'competition' => 'N18A', 'team' => 7],
            ['id' => 12, 'competition' => 'N18', 'team' => 7],
            ['id' => 13, 'competition' => 'N1D', 'team' => 7],
            ['id' => 14, 'competition' => 'N18', 'team' => 8],
        ]);
    }

    public function testATeamLineOfACategoryListsTheEngagementsOfTheTeamInTheCategory(): void
    {
        $line = new Line('7.1.1', '5635', 20, 'Équipe X — U18', Line::SOURCE_TEAM, '7:U18');

        self::assertSame([['id' => 11, 'competition' => 'N18A'], ['id' => 12, 'competition' => 'N18']], self::engagements()->of($line));
    }

    public function testARankingLineListsTheEngagementOfTheTeamInTheRankedCompetition(): void
    {
        $line = new Line('7.4.1', '5635', 40, 'Champion N18', Line::SOURCE_TEAM, '7:N18');

        self::assertSame([['id' => 12, 'competition' => 'N18']], self::engagements()->of($line));
    }

    public function testALineThatIsNotAboutATeamHasNoEngagement(): void
    {
        self::assertSame([], self::engagements()->of(new Line('7.3.1', '5635', 10, 'Arbitre', Line::SOURCE_LICENSEE, '123', 123)));
        self::assertSame([], self::engagements()->of(new Line('7.1.1', '5635', 20, 'Équipe', Line::SOURCE_TEAM, '7:UNKNOWN')));
    }
}
