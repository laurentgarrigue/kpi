<?php

namespace App\Entente;

/** A refused operation on an entente, with the HTTP status to answer. */
final class EntenteError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }
}
