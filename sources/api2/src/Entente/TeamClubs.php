<?php

namespace App\Entente;

/** Clubs whose licensees may play in a team for a season (DOC/specs/PAGE_ENTENTES.md § 3). */
final class TeamClubs
{
    public function __construct(
        private readonly EntenteRepository $ententes,
        private readonly SelectionClubs $selections,
    ) {
    }

    /** @return list<string>|null the club of the team then its partners; null for a selection, open to every club */
    public function of(string $season, int $teamNumber, string $clubCode): ?array
    {
        return $this->selections->contains($clubCode) ? null : [$clubCode, ...$this->ententes->partnersOf($season, $teamNumber)];
    }
}
