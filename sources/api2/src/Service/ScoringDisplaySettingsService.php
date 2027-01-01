<?php

namespace App\Service;

use App\Scoring\OverlayOptions;
use Doctrine\DBAL\Connection;

/**
 * Settings of the video overlays, resolved by specificity: server defaults → event → pitch, and for the direct overlays
 * server defaults → every channel → one channel. A NULL column means « inherit », never « zero ».
 */
class ScoringDisplaySettingsService
{
    /** « Event » of the direct overlays, whose `pitch` is the channel: kp_evenement ids start at 1. */
    public const DIRECT = 0;

    /** Server defaults, delays in seconds (PAGE_INCRUSTATION.md § 7). */
    private const EVENT_DEFAULTS = [
        // Half-time score shown 5 s after the period ends, until the next period starts
        'halftimeScoreDelay' => 5,
        // Final score shown 5 s after the last period ends (or as soon as status = END)
        'finalScoreDelay' => 5,
        'finalScoreDuration' => 120,
        // Then the presentation of the next match
        'nextGameDelay' => 10,
        'nextGameDuration' => 0, // 0 = until kick-off
        // Alpha for OBS by default, a colour for chroma keying
        'background' => 'transparent',
        'styleId' => 'default',
        'blocks' => null, // those of the link
        'teamFormat' => 'inter',
        'lang' => 'fr',
    ];

    /** The short link of a channel is enough by itself: everything is shown, with the clubs' full names. */
    private const DIRECT_DEFAULTS = [
        'blocks' => 'score,clock,shotclock,penalty,next',
        'teamFormat' => 'club',
    ] + self::EVENT_DEFAULTS;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /** @return array<string, string|int|null> */
    public function defaults(int $event): array
    {
        return $event === self::DIRECT ? self::DIRECT_DEFAULTS : self::EVENT_DEFAULTS;
    }

    /** @return array<string, string|int|null> */
    public function resolve(int $event, string $pitch): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM scoring_display_settings
             WHERE id_event = ? AND (pitch IS NULL OR pitch = ?)
             ORDER BY pitch IS NULL DESC', // general row first, pitch row last (wins)
            [$event, $pitch]
        );

        $settings = $this->defaults($event);
        foreach ($rows as $row) {
            foreach (OverlayOptions::COLUMNS as $option => $column) {
                if ($row[$column] !== null && $row[$column] !== '') {
                    $settings[$option] = is_numeric($row[$column]) ? (int) $row[$column] : $row[$column];
                }
            }
        }

        return $settings;
    }

    /**
     * What the settings form needs: the stored rows, what an empty field falls back to, and the values to choose from.
     *
     * @return array{settings: list<array<string, mixed>>, defaults: array<string, string|int|null>, choices: array<string, list<string|int>>}
     */
    public function form(int $event): array
    {
        return [
            'settings' => $this->connection->fetchAllAssociative(
                'SELECT * FROM scoring_display_settings WHERE id_event = ? ORDER BY pitch IS NULL DESC, pitch',
                [$event]
            ),
            'defaults' => $this->defaults($event),
            'choices' => OverlayOptions::choices($event === self::DIRECT),
        ];
    }

    /**
     * Stores the options present in $data; $pitch = null for the whole event (or every channel).
     *
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException value out of its list
     */
    public function save(int $event, ?string $pitch, array $data): void
    {
        // « <=> »: the general row has a NULL pitch, which a UNIQUE key does not hold unique.
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM scoring_display_settings WHERE id_event = ? AND pitch <=> ?',
            [$event, $pitch]
        );

        $values = [];
        foreach (OverlayOptions::COLUMNS as $option => $column) {
            if (array_key_exists($option, $data)) {
                $values[$column] = OverlayOptions::normalise($option, $data[$option], $row[$column] ?? null, $event === self::DIRECT);
            }
        }
        if ($values === []) {
            return;
        }

        if ($row === false) {
            $this->connection->insert('scoring_display_settings', ['id_event' => $event, 'pitch' => $pitch] + $values);
        } else {
            $this->connection->update('scoring_display_settings', $values, ['id' => $row['id']]);
        }
    }
}
