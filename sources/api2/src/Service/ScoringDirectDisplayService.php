<?php

namespace App\Service;

use App\Scoring\DirectChannel;
use App\Scoring\DirectFollowOutcome;
use Doctrine\DBAL\Connection;

/**
 * Direct overlay channels (FEATURE_DIRECT_OVERLAY.md): the scoring table decides which match a channel shows. No
 * event, date or publication is involved, unlike ScoringProgramService which computes the match of an event's pitch.
 */
class ScoringDirectDisplayService
{
    /** A forgotten link goes dark this long after the last sending by hand (R5). */
    private const LIFETIME = '+12 hours';

    private const DATETIME = 'Y-m-d H:i:s';
    private const WAITING = 'ATT';
    private const RUNNING = 'ON';
    private const ENDED = 'END';

    public function __construct(
        private readonly Connection $connection,
        private readonly ScoringLiveService $live,
        private readonly ScoringProgramService $program,
        private readonly ScoringDirectDisplayNotifier $notifier,
        private readonly ScoringDisplaySettingsService $settings,
    ) {
    }

    /**
     * Channel proposed for a match: the one it is on air on, else `<place>-<pitch>`. Null when the match is unknown.
     */
    public function channelFor(int $matchId): ?string
    {
        $default = $this->defaultChannel($matchId);
        if ($default === null) {
            return null;
        }

        $onAir = $this->connection->fetchOne(
            'SELECT channel FROM scoring_direct_display
             WHERE id_match = ? AND active = 1 AND expires_at > ? ORDER BY sent_at DESC LIMIT 1',
            [$matchId, date(self::DATETIME)]
        );

        return $onAir !== false ? (string) $onAir : $default;
    }

    private function defaultChannel(int $matchId): ?string
    {
        $match = $this->connection->fetchAssociative(
            'SELECT j.Lieu place, m.Terrain pitch FROM kp_match m INNER JOIN kp_journee j ON j.Id = m.Id_journee WHERE m.Id = ?',
            [$matchId]
        );

        return $match === false ? null : DirectChannel::defaultFor($match['place'], $match['pitch']);
    }

    /**
     * What the channel is showing, for the console. Null when nothing is on air.
     *
     * @return array{matchId:int,numero:?int,equipeA:?string,equipeB:?string,statut:string,sentAt:string,expiresAt:string}|null
     */
    public function onAir(string $channel): ?array
    {
        $row = $this->activeRow($channel);
        $match = $row === null ? null : $this->program->matchById((int) $row['id_match']);
        if ($row === null || $match === null) {
            return null;
        }

        return [
            'matchId' => $match['id'],
            'numero' => $match['numero'],
            'equipeA' => $match['equipeA'],
            'equipeB' => $match['equipeB'],
            'statut' => $match['statut'],
            'sentAt' => (new \DateTimeImmutable($row['sent_at']))->format(\DateTimeInterface::ATOM),
            'expiresAt' => (new \DateTimeImmutable($row['expires_at']))->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Channels on air, latest sending first, for their control in TV → Incrustations.
     *
     * @return list<array{channel:string,sentBy:string,onAir:array<string,mixed>}>
     */
    public function active(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT channel, sent_by FROM scoring_direct_display WHERE active = 1 AND expires_at > ? ORDER BY sent_at DESC',
            [date(self::DATETIME)]
        );

        $active = [];
        foreach ($rows as $row) {
            $onAir = $this->onAir((string) $row['channel']);
            if ($onAir !== null) {
                $active[] = ['channel' => (string) $row['channel'], 'sentBy' => (string) $row['sent_by'], 'onAir' => $onAir];
            }
        }

        return $active;
    }

    /**
     * Every channel already used, on air or not: those that can have settings of their own.
     *
     * @return list<string>
     */
    public function knownChannels(): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn('SELECT channel FROM scoring_direct_display ORDER BY channel'));
    }

    /**
     * Stores options of one channel, or of all of them (null), and applies them at once to what is on air.
     *
     * @param array<string, mixed> $options
     *
     * @throws \InvalidArgumentException value out of its list
     */
    public function saveSettings(?string $channel, array $options): void
    {
        $this->settings->save(ScoringDisplaySettingsService::DIRECT, $channel, $options);
        foreach ($channel === null ? array_column($this->active(), 'channel') : [$channel] as $changed) {
            $this->notifier->channelChanged($changed);
        }
    }

    /** True when sending this match would take another one, not ended, off the air (R3). */
    public function wouldReplaceARunningMatch(string $channel, int $matchId): bool
    {
        $onAir = $this->onAir($channel);

        return $onAir !== null && $onAir['matchId'] !== $matchId && $onAir['statut'] !== self::ENDED;
    }

    public function send(string $channel, int $matchId, string $userCode): void
    {
        // The overlay reads the live state: create it for a match never opened in the console.
        $this->live->ensureState($matchId);

        $now = new \DateTimeImmutable();
        $this->connection->executeStatement(
            'INSERT INTO scoring_direct_display (channel, id_match, active, sent_by, sent_at, expires_at)
             VALUES (?, ?, 1, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id_match = VALUES(id_match), active = 1, sent_by = VALUES(sent_by),
                sent_at = VALUES(sent_at), expires_at = VALUES(expires_at)',
            [$channel, $matchId, $userCode, $now->format(self::DATETIME), $now->modify(self::LIFETIME)->format(self::DATETIME)]
        );
        $this->notifier->channelChanged($channel);
    }

    /**
     * The console that put $from on air has loaded $matchId: chain it on the same channel (§ 3bis). The expiry is NOT
     * extended, so that a forgotten console stops by itself. $force = the operator confirmed.
     */
    public function follow(string $channel, int $from, int $matchId, string $userCode, bool $force): DirectFollowOutcome
    {
        $onAir = $this->onAir($channel);
        if ($onAir === null || $onAir['matchId'] !== $from) {
            return DirectFollowOutcome::Stopped;
        }
        if ($this->live->ensureState($matchId)['statut'] === self::ENDED) {
            return DirectFollowOutcome::Ended;
        }
        if (!$force && $onAir['statut'] === self::RUNNING) {
            return DirectFollowOutcome::ConfirmRunning;
        }
        if (!$force && $this->defaultChannel($from) !== $this->defaultChannel($matchId)) {
            return DirectFollowOutcome::ConfirmPitch;
        }

        // « id_match = $from » again: another table may have taken the channel since the read above.
        $sent = $this->connection->executeStatement(
            'UPDATE scoring_direct_display SET id_match = ?, sent_by = ?, sent_at = ?
             WHERE channel = ? AND id_match = ? AND active = 1',
            [$matchId, $userCode, date(self::DATETIME), $channel, $from]
        );
        if ($sent === 0) {
            return DirectFollowOutcome::Stopped;
        }
        $this->notifier->channelChanged($channel);

        return DirectFollowOutcome::Sent;
    }

    /** Takes this match off the air; another one sent meanwhile on the same channel is left alone. */
    public function stop(string $channel, int $matchId): void
    {
        $this->connection->executeStatement(
            'UPDATE scoring_direct_display SET active = 0 WHERE channel = ? AND id_match = ?',
            [$channel, $matchId]
        );
        $this->notifier->channelChanged($channel);
    }

    /**
     * Program AND state of the channel in one answer, with the shapes of /scoring/program and /scoring/state. A
     * waiting match is its own « next » one, so that the overlay presents it before kick-off.
     *
     * @return array<string,mixed>
     */
    public function getProgram(string $channel): array
    {
        $row = $this->activeRow($channel);
        $current = $row === null ? null : $this->program->matchById((int) $row['id_match']);
        $state = $current === null ? null : $this->live->getState($current['id']);

        return [
            'channel' => $channel,
            'current' => $current,
            'next' => $current !== null && $current['statut'] === self::WAITING ? $current : null,
            'state' => $state === null ? null : ['exists' => true] + $state,
            'settings' => $this->settings->resolve(ScoringDisplaySettingsService::DIRECT, $channel),
            'topicBase' => ScoringDirectDisplayNotifier::topicBase($channel),
        ];
    }

    /** @return array{id_match:int|string,sent_at:string,expires_at:string}|null */
    private function activeRow(string $channel): ?array
    {
        /** @var array{id_match:int|string,sent_at:string,expires_at:string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id_match, sent_at, expires_at FROM scoring_direct_display
             WHERE channel = ? AND active = 1 AND expires_at > ?',
            [$channel, date(self::DATETIME)]
        );

        return $row === false ? null : $row;
    }
}
