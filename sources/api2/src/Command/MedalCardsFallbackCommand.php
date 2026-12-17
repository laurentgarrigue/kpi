<?php

namespace App\Command;

use App\MatchMedals\Card\MedalCards;
use App\Pdf\PdfRenderingFailed;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Fallback images of the published medals (FEATURE_MEDAL_SHARING.md § 11.4): at each deployment and after a change of the catalogue. */
#[AsCommand(name: 'app:medal-cards:fallback', description: 'Render the fallback image of every published medal, in every format and language')]
final class MedalCardsFallbackCommand extends Command
{
    /** A console run has no visitor waiting: Gotenberg gets the time of a PDF */
    private const TIMEOUT_SECONDS = 30.0;

    public function __construct(private readonly MedalCards $cards)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $count = $this->cards->renderFallbacks(self::TIMEOUT_SECONDS);
        } catch (PdfRenderingFailed $e) {
            $io->error('Gotenberg: ' . $e->getMessage());

            return Command::FAILURE;
        }
        $io->writeln(sprintf('%s medal fallback images: %d rendered', date('Y-m-d H:i'), $count));

        return Command::SUCCESS;
    }
}
