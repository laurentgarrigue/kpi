<?php

namespace App\Game;

use Doctrine\DBAL\Connection;

/**
 * Retrouve le match actuel d'un ancien Id renuméroté (`kp_match_renumber`, MATCH_ID_RENUMBERING.md § 4) : la feuille
 * imprimée avant la migration porte l'ancien Id dans son QR code et en dessous.
 */
class RenumberedMatches
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return int|null le nouvel Id d'un ancien Id gardé, l'Id lui-même s'il existe, null sinon */
    public function currentId(int $id): ?int
    {
        $newId = $this->connection->fetchOne('SELECT new_id FROM kp_match_renumber WHERE old_id = ?', [$id]);
        if ($newId !== false) {
            return (int) $newId;
        }

        return $this->connection->fetchOne('SELECT Id FROM kp_match WHERE Id = ?', [$id]) === false ? null : $id;
    }
}
