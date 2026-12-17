<?php

namespace App\Command;

use App\MatchMedals\Card\MedalCardCache;
use App\MatchMedals\Share\MedalShareToken;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Cache of the medal cards (FEATURE_MEDAL_SHARING.md § 10, § 11.3): the cards not read for 90 days (cron), or every card
 * of one attribution (--token, anonymisation of a licensee).
 */
#[AsCommand(name: 'app:medal-cards:purge', description: 'Delete the medal cards not read for 90 days, or the cards of one share token')]
final class MedalCardsPurgeCommand extends Command
{
    public function __construct(private readonly MedalCardCache $cache)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('token', null, InputOption::VALUE_REQUIRED, 'Delete every card of this share token');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $token = $input->getOption('token');
        if ($token !== null) {
            if (!MedalShareToken::isWellFormed($token)) {
                $io->error('Invalid share token');

                return Command::INVALID;
            }
            $io->writeln(sprintf('%s medal cards: %d deleted for %s', date('Y-m-d H:i'), $this->cache->purgeToken($token), $token));

            return Command::SUCCESS;
        }
        $io->writeln(sprintf('%s medal cards: %d not read for %d days deleted', date('Y-m-d H:i'), $this->cache->purge(new \DateTimeImmutable()), MedalCardCache::PURGE_AFTER_DAYS));

        return Command::SUCCESS;
    }
}
