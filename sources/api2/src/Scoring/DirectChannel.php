<?php

namespace App\Scoring;

use App\Cms\CmsRules;

/**
 * Name of a direct overlay channel (FEATURE_DIRECT_OVERLAY.md § 3, R1): `<place>-<pitch>` by default.
 *
 * The name is an opaque key: it is built from the place and the pitch but NEVER split back, so a place that
 * already holds a hyphen (Corbeil-Essonnes) needs no special case.
 */
final class DirectChannel
{
    /** Longest default name: place (50) + hyphen + pitch (30), with room for transliterated letters. */
    public const MAX_LENGTH = 100;

    private const DEFAULT_PITCH = '1';

    public static function defaultFor(?string $place, ?string $pitch): string
    {
        $pitch = CmsRules::slugify((string) $pitch) ?: self::DEFAULT_PITCH;
        $place = CmsRules::slugify((string) $place);

        return $place === '' ? $pitch : "{$place}-{$pitch}";
    }

    /** Canonical form of a typed name or of the one of a URL; null when nothing usable is left. */
    public static function normalise(string $name): ?string
    {
        if (mb_strlen($name) > self::MAX_LENGTH) {
            return null;
        }

        return CmsRules::slugify($name) ?: null;
    }
}
