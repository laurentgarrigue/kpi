<?php

namespace App\MatchMedals\Card;

/** Formats of a medal card (FEATURE_MEDAL_SHARING.md § 4.2, SHARE-08). */
enum MedalCardFormat: string
{
    case Square = 'square';
    case Story = 'story';
    /** Preview of a shared link (og:image): no QR code, the link is clickable. */
    case Og = 'og';

    public function width(): int
    {
        return $this === self::Og ? 1200 : 1080;
    }

    public function height(): int
    {
        return match ($this) {
            self::Square => 1080,
            self::Story => 1920,
            self::Og => 630,
        };
    }

    public function hasQrCode(): bool
    {
        return $this !== self::Og;
    }
}
