<?php

namespace App\Tests\Unit\Gameday;

use App\Gameday\GamedayIdGenerator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/** GID-3 (GAMEDAY_ID_GENERATOR.md § 3.2). */
final class GamedayIdGeneratorTest extends TestCase
{
    private function generatorSeeing(mixed $maxLocalId): GamedayIdGenerator
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn($maxLocalId);

        return new GamedayIdGenerator($connection);
    }

    public function testNextStartsAtTheFirstLocalIdWhenThereIsNoLocalGameday(): void
    {
        self::assertSame(GamedayIdGenerator::FIRST_LOCAL_ID, $this->generatorSeeing(null)->next());
    }

    public function testNextFollowsTheHighestLocalId(): void
    {
        self::assertSame(10212, $this->generatorSeeing('10211')->next());
    }

    public function testNextIsAskedOnlyForTheLocalRange(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')
            ->with(self::anything(), [3000, 19000001])
            ->willReturn(null);

        (new GamedayIdGenerator($connection))->next();
    }

    public function testNextRefusesToEnterTheFederalRange(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->generatorSeeing((string) (GamedayIdGenerator::FIRST_FEDERAL_ID - 1))->next();
    }

    public function testLastLocalIdIsStillHanded(): void
    {
        self::assertSame(
            GamedayIdGenerator::FIRST_FEDERAL_ID - 1,
            $this->generatorSeeing((string) (GamedayIdGenerator::FIRST_FEDERAL_ID - 2))->next()
        );
    }
}
