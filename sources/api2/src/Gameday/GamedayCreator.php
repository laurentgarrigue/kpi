<?php

namespace App\Gameday;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Point d'entrée unique pour créer une journée : attribue l'Id (GamedayIdGenerator) et le rejoue avec le suivant quand
 * un autre accès l'a pris entre son calcul et l'insertion (GAMEDAY_IMPORT_AND_CREATION_SAFETY.md, R-d). Pas de verrou :
 * la collision est rare, et une transaction de copie en cours n'est pas bloquée (une clé dupliquée n'annule que
 * l'instruction).
 */
class GamedayCreator
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(private readonly GamedayIdGenerator $ids)
    {
    }

    /**
     * @param callable(int): mixed $insert insère la journée sous l'Id reçu (sa valeur de retour est ignorée)
     *
     * @return int l'Id sous lequel la journée a été insérée
     *
     * @throws \RuntimeException si l'Id est repris à chacun des essais
     */
    public function insertWithNextId(callable $insert): int
    {
        for ($attempt = 1; ; ++$attempt) {
            $id = $this->ids->next();
            try {
                $insert($id);

                return $id;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw new \RuntimeException(sprintf('Impossible d\'attribuer un Id de journée après %d essais.', self::MAX_ATTEMPTS), 0, $e);
                }
            }
        }
    }
}
