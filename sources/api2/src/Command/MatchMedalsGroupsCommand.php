<?php

namespace App\Command;

use App\MatchMedals\GroupMedalService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Group medals of one season, for its groups that are over (FEATURE_MATCH_MEDALS.md § 13.5). */
#[AsCommand(name: 'app:match-medals:groups', description: 'Compute the group medals of one season (finished groups only)')]
final class MatchMedalsGroupsCommand extends Command
{
    public function __construct(private readonly GroupMedalService $groups)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('season', null, InputOption::VALUE_REQUIRED, 'Season, e.g. 2027');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $season = (string) $input->getOption('season');
        if (preg_match('/^\d{4}$/', $season) !== 1) {
            $io->error('--season=YYYY is required.');

            return Command::INVALID;
        }
        $result = $this->groups->computeSeason($season);
        $io->success(sprintf('Season %s: %d finished groups, %d group medals.', $season, $result['groups'], $result['medals']));

        return Command::SUCCESS;
    }
}
