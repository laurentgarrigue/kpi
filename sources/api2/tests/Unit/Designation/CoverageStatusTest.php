<?php

namespace App\Tests\Unit\Designation;

use App\Designation\CoverageHolder;
use App\Designation\CoverageStatus;
use App\Designation\Requirement;
use PHPUnit\Framework\TestCase;

/** États d'une case du suivi de couverture (FEATURE_DESIGNATIONS.md D26, SUI-01, SUI-04). */
final class CoverageStatusTest extends TestCase
{
    public function testSui01ARequiredRoleWithoutHolderIsRed(): void
    {
        self::assertSame(CoverageStatus::Red, CoverageStatus::of(Requirement::Required, []));
    }

    public function testSui01ARoleWithoutMeaningAtThisLevelIsNotApplicable(): void
    {
        self::assertSame(CoverageStatus::NotApplicable, CoverageStatus::of(Requirement::NotApplicable, []));
    }

    public function testAnOptionalRoleWithoutHolderIsEmpty(): void
    {
        self::assertSame(CoverageStatus::Empty, CoverageStatus::of(Requirement::Optional, []));
    }

    public function testAHolderWithAnEmailIsGreenWithoutWarning(): void
    {
        self::assertSame(CoverageStatus::Green, CoverageStatus::of(Requirement::Required, [new CoverageHolder(true)]));
        self::assertSame(CoverageStatus::Green, CoverageStatus::of(Requirement::Optional, [new CoverageHolder(true)]));
        self::assertSame([], (new CoverageHolder(true))->warnings());
    }

    public function testSui04AHolderWithoutEmailIsGreenButWarned(): void
    {
        self::assertSame(CoverageStatus::Green, CoverageStatus::of(Requirement::Required, [new CoverageHolder(false)]));
        self::assertSame(CoverageStatus::Green, CoverageStatus::of(Requirement::Optional, [new CoverageHolder(true), new CoverageHolder(false)]));
        self::assertSame(['no_email'], (new CoverageHolder(false))->warnings());
    }
}
