<?php

namespace App\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Tells the direct overlays that something moved (FEATURE_DIRECT_OVERLAY.md § 6), without the worker.
 *
 * The message carries no data: the overlay refetches the whole channel on every message, so losing or repeating one
 * is harmless. That is why it can bypass scoring_outbox, whose ordering and delivery guarantees stay untouched.
 *
 * Sent on kernel.terminate: the transaction is committed and the console already has its answer, so a slow or dead
 * hub never holds the scoring table back.
 */
class ScoringDirectDisplayNotifier implements ResetInterface
{
    /** SSE type already handled by the overlay as « reload everything » (app4 utils/scoringSse.ts). */
    private const MESSAGE_TYPE = 'program';

    /** @var array<int, true> */
    private array $matches = [];

    /** @var array<string, true> */
    private array $channels = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function topicBase(string $channel): string
    {
        return "/scoring/direct/{$channel}";
    }

    public function matchChanged(int $matchId): void
    {
        $this->matches[$matchId] = true;
    }

    public function channelChanged(string $channel): void
    {
        $this->channels[$channel] = true;
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function flush(): void
    {
        if ($this->matches === [] && $this->channels === []) {
            return;
        }

        try {
            foreach ($this->channelsToNotify() as $channel) {
                $this->hub->publish(new Update(
                    self::topicBase($channel) . '/' . self::MESSAGE_TYPE,
                    (string) json_encode(['type' => self::MESSAGE_TYPE]),
                    type: self::MESSAGE_TYPE,
                ));
            }
        } catch (\Throwable $e) {
            // Best effort: the overlay resynchronises by itself a few seconds later.
            $this->logger->warning('Direct overlay signal not sent: {error}', ['error' => $e->getMessage()]);
        } finally {
            $this->reset();
        }
    }

    /** FrankenPHP keeps the service in memory: nothing may leak into the next request. */
    public function reset(): void
    {
        $this->matches = [];
        $this->channels = [];
    }

    /** @return list<string> */
    private function channelsToNotify(): array
    {
        $onAir = $this->matches === [] ? [] : $this->connection->fetchFirstColumn(
            'SELECT channel FROM scoring_direct_display WHERE active = 1 AND id_match IN (?)',
            [array_keys($this->matches)],
            [ArrayParameterType::INTEGER]
        );

        // Numeric channel names come back as int keys.
        return array_values(array_unique(array_map(strval(...), [...array_keys($this->channels), ...$onAir])));
    }
}
