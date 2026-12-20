<?php

namespace App\Tests\Unit\ClubRanking;

use App\ClubRanking\Model\Rule;
use App\ClubRanking\Model\RuleParamSpecs;
use App\ClubRanking\Model\RuleType;
use PHPUnit\Framework\TestCase;

/** Aide à la saisie des paramètres (JSON) d'une rubrique (PAGE_CLASSEMENT_NATIONAL_CLUBS.md § 3.3). */
final class RuleParamSpecsTest extends TestCase
{
    public function testEveryCalculationTypeIsDocumented(): void
    {
        self::assertEqualsCanonicalizing(array_map(static fn (RuleType $type): string => $type->value, RuleType::cases()), array_keys(RuleParamSpecs::all()));
    }

    public function testTheTemplateOfATypeOnlyUsesItsOwnParameters(): void
    {
        foreach (RuleParamSpecs::all() as $type => $spec) {
            self::assertSame([], array_diff(array_keys($spec['template']), array_column($spec['params'], 'name')), $type);
        }
    }

    public function testAMisspelledParameterIsReported(): void
    {
        $rule = new Rule('7.1', 2, 'Licenciés', 'Licenciés', 15, RuleType::LicenseeInTeam, ['categories' => ['N1D'], 'entente' => false]);

        $errors = RuleParamSpecs::unknown($rule);

        self::assertCount(1, $errors);
        self::assertStringContainsString('« entente »', $errors[0]);
    }

    public function testTheParametersOfTheSeededScalesAreKnown(): void
    {
        $rule = new Rule('7.1', 1, 'Équipe', 'Équipe', 20, RuleType::TeamOfClub, ['categories' => ['N1D'], 'ententes' => true, 'require_played' => true, 'team_club' => true]);

        self::assertSame([], RuleParamSpecs::unknown($rule));
    }
}
