<?php

namespace App\Exception;

/**
 * L'import d'un événement reprend l'Id d'une journée qui désigne déjà une AUTRE journée en base (autre compétition ou
 * autre saison, hors de l'événement) : rien n'est écrit (GAMEDAY_IMPORT_AND_CREATION_SAFETY.md, EIS-1).
 */
class EventImportConflictException extends \RuntimeException
{
    /**
     * @param list<array{id: int, database: array{competition: string, season: string}, file: array{competition: string, season: string}}> $conflicts
     */
    public function __construct(private readonly array $conflicts)
    {
        parent::__construct(sprintf('Import refusé : %d journée(s) du fichier portent l\'Id d\'une autre journée déjà en base.', count($conflicts)));
    }

    /** @return list<array{id: int, database: array{competition: string, season: string}, file: array{competition: string, season: string}}> */
    public function getConflicts(): array
    {
        return $this->conflicts;
    }
}
