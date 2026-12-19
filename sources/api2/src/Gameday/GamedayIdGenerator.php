<?php

namespace App\Gameday;

use App\PublicResults\Scope\EventScopeFactory;
use Doctrine\DBAL\Connection;

/**
 * Seule source des nouveaux identifiants de journée (`kp_journee.Id`, sans AUTO_INCREMENT) côté api2.
 *
 * Les Id fédéraux (import du calendrier, Id ≥ 19000001) sont réservés : ils ne servent jamais de graine, sinon la
 * numérotation suivrait la plus haute journée fédérale (GAMEDAY_ID_GENERATOR.md § 2.2). Un Id sous 3000 serait lu
 * comme un événement par app2 : la plage locale commence donc à FIRST_GAMEDAY_ID.
 */
class GamedayIdGenerator
{
    public const FIRST_LOCAL_ID = EventScopeFactory::FIRST_GAMEDAY_ID;
    public const FIRST_FEDERAL_ID = 19000001;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @throws \RuntimeException si la plage locale est pleine
     */
    public function next(): int
    {
        $nextId = $this->highestLocalId() + 1;

        if ($nextId >= self::FIRST_FEDERAL_ID) {
            throw new \RuntimeException('Plage locale des identifiants de journée pleine : impossible de créer une journée.');
        }

        return $nextId;
    }

    /** Plus grand Id de la plage locale, ou FIRST_LOCAL_ID - 1 quand elle est vide. */
    public function highestLocalId(): int
    {
        $maxLocalId = $this->connection->fetchOne(
            'SELECT MAX(Id) FROM kp_journee WHERE Id >= ? AND Id < ?',
            [self::FIRST_LOCAL_ID, self::FIRST_FEDERAL_ID]
        );

        return $maxLocalId === null || $maxLocalId === false ? self::FIRST_LOCAL_ID - 1 : (int) $maxLocalId;
    }
}
