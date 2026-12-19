<?php

namespace App\Command;

use App\MatchMedals\Card\MedalCards;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Night prerendering of the rare cards (FEATURE_MEDAL_SHARING.md § 11.5, SHARE-19), cron at 03:00: the games whose medals
 * were computed since the day before. --season (with --since, a first match day) for the reveal of a season.
 */
#[AsCommand(name: 'app:medal-cards:prerender', description: 'Render the square French card of the 3-stars-and-more attributions, one at a time')]
final class MedalCardsPrerenderCommand extends Command
{
    public function __construct(private readonly MedalCards $cards)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('season', null, InputOption::VALUE_REQUIRED, 'Every game of a season (AAAA) instead of the games computed since the day before')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'With --season: only the games played from this day (AAAA-MM-JJ)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $season = $input->getOption('season');
        $since = $input->getOption('since');
        if (($season !== null && preg_match('/^\d{4}$/', $season) !== 1)
            || ($since !== null && ($season === null || !self::isDate($since)))) {
            $io->error('Usage: --season=AAAA [--since=AAAA-MM-JJ]');

            return Command::INVALID;
        }
        $counts = $this->cards->prerender(null, $season, $since);
        $io->writeln(sprintf('%s medal cards: %d rendered, %d not rendered (Gotenberg busy or unavailable)', date('Y-m-d H:i'), $counts['rendered'], $counts['fallback']));

        return Command::SUCCESS;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
