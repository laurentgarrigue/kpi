<?php

namespace App\Gameday;

use Doctrine\DBAL\Connection;

/**
 * Retrouve la journée actuelle d'un ancien Id renumérotée par la migration de l'option B
 * (`kp_journee_renumber`, GAMEDAY_ID_GENERATOR.md § 5) : sert à rediriger les anciens liens.
 */
class RenumberedGamedays
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return int|null le nouvel Id, ou null si cet Id n'a jamais été renumérotée */
    public function currentId(int $oldId): ?int
    {
        $newId = $this->connection->fetchOne('SELECT new_id FROM kp_journee_renumber WHERE old_id = ?', [$oldId]);

        return $newId === false ? null : (int) $newId;
    }
}
