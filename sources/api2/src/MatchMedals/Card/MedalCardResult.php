<?php

namespace App\MatchMedals\Card;

/** What the card endpoint answers: the image, the fallback image of the medal, or not found. */
final readonly class MedalCardResult
{
    private function __construct(public ?string $jpeg, public ?string $fallbackCode)
    {
    }

    public static function image(string $jpeg): self
    {
        return new self($jpeg, null);
    }

    public static function fallback(string $code): self
    {
        return new self(null, $code);
    }

    public static function notFound(): self
    {
        return new self(null, null);
    }
}
