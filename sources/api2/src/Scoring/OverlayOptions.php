<?php

namespace App\Scoring;

/**
 * Options of the video overlays and the values each one accepts (PAGE_INCRUSTATION.md § 7, FEATURE_DIRECT_OVERLAY.md
 * § 5bis). Single source: app4 builds its lists from these, and the API refuses anything else.
 */
final class OverlayOptions
{
    /** Option => column of scoring_display_settings. */
    public const COLUMNS = [
        'blocks' => 'blocks',
        'teamFormat' => 'team_format',
        'lang' => 'lang',
        'background' => 'background',
        'halftimeScoreDelay' => 'halftime_score_delay',
        'finalScoreDelay' => 'final_score_delay',
        'finalScoreDuration' => 'final_score_duration',
        'nextGameDelay' => 'next_game_delay',
        'nextGameDuration' => 'next_game_duration',
        'styleId' => 'style_id',
    ];

    private const BLOCKS = 'blocks';
    /** In seconds. */
    private const DELAYS = [0, 3, 5, 8, 10, 15, 20, 30, 45, 60, 90, 120, 180, 300, 600];

    /** `blocks` takes several of its values, the other options one. « fact » and « teams » are not drawn yet. */
    private const DIRECT_CHOICES = [
        self::BLOCKS => ['score', 'clock', 'shotclock', 'penalty', 'next'],
        'teamFormat' => ['club', 'inter'],
        'lang' => ['fr', 'en'],
        // CSS colours: lime is the pure green of chroma keying.
        'background' => ['transparent', 'magenta', 'lime', 'blue', 'black'],
        'halftimeScoreDelay' => self::DELAYS,
        'finalScoreDelay' => self::DELAYS,
    ];

    /** An event also chains its matches; on a direct channel the scoring table does. */
    private const EVENT_CHOICES = self::DIRECT_CHOICES + [
        'finalScoreDuration' => self::DELAYS,
        'nextGameDelay' => self::DELAYS,
        'nextGameDuration' => self::DELAYS,
    ];

    /** @return array<string, list<string|int>> */
    public static function choices(bool $direct): array
    {
        return $direct ? self::DIRECT_CHOICES : self::EVENT_CHOICES;
    }

    /**
     * Value to store: null = inherit, blocks as a list in the order of the choices.
     *
     * $stored is the value in place, always accepted again: one set before the lists existed must not block the saving of
     * the other options.
     *
     * @throws \InvalidArgumentException value out of the list
     */
    public static function normalise(string $option, mixed $value, string|int|null $stored, bool $direct): string|int|null
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (is_scalar($value) && (string) $value === (string) $stored) {
            return $stored;
        }

        $choices = self::choices($direct)[$option] ?? [];
        if ($option === self::BLOCKS) {
            $blocks = is_array($value) ? $value : explode(',', (string) $value);
            if (array_diff($blocks, $choices) === []) {
                return implode(',', array_intersect($choices, $blocks));
            }
        } elseif (is_scalar($value)) {
            foreach ($choices as $choice) {
                if ((string) $choice === (string) $value) {
                    return $choice;
                }
            }
        }

        throw new \InvalidArgumentException("Invalid value for {$option}");
    }
}
