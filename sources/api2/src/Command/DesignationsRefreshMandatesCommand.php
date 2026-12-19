<?php

namespace App\Command;

use App\Designation\DesignationRepository;
use App\Designation\GeneratedMandates;
use App\Designation\RoleCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Recalcule les mandats générés d'une saison depuis ses Désignations (FEATURE_DESIGNATIONS.md D6, MAN-14). */
#[AsCommand(
    name: 'app:designations:refresh-mandates',
    description: 'Recalcule les mandats générés par les Désignations d\'une saison (un par compte et par profil)',
)]
final class DesignationsRefreshMandatesCommand extends Command
{
    public function __construct(
        private readonly DesignationRepository $designations,
        private readonly GeneratedMandates $mandates,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('season', null, InputOption::VALUE_REQUIRED, 'Saison à recalculer (ex. 2026)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $season = (string) $input->getOption('season');
        if ($season === '') {
            $io->error('--season est obligatoire.');

            return Command::INVALID;
        }

        $refreshed = [];
        foreach ($this->designations->ofSeason($season) as $designation) {
            $sharing = RoleCatalog::sharingMandate($designation->role);
            if ($sharing === []) {
                continue;
            }
            $key = "{$designation->matric}|{$sharing[0]}";
            if (!isset($refreshed[$key])) {
                $refreshed[$key] = true;
                $this->mandates->refresh($designation->matric, $season, $designation->role);
            }
        }
        $io->success(sprintf('%d mandat(s) recalculé(s) pour la saison %s.', count($refreshed), $season));

        return Command::SUCCESS;
    }
}
