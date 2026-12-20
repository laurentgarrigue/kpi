<?php

namespace App\Event;

/** Nature d'un événement : confirmée par un profil 1–2, proposée par KPI, et l'effective (N5). */
final class EventNatureView
{
    public function __construct(
        public readonly ?EventNature $confirmed,
        public readonly ?EventNature $proposed,
    ) {
    }

    public function effective(): ?EventNature
    {
        return $this->confirmed ?? $this->proposed;
    }

    /** @return array{nature: ?string, proposedNature: ?string, effectiveNature: ?string} */
    public function toArray(): array
    {
        return [
            'nature' => $this->confirmed?->value,
            'proposedNature' => $this->proposed?->value,
            'effectiveNature' => $this->effective()?->value,
        ];
    }
}
