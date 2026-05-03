<?php

namespace App\Command;

use App\Repository\RapportsIaRepository;
use App\Service\CrisisAlertService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:backfill-crisis-alerts',
    description: 'Create missing doctor notifications and medical alerts for existing critical AI preconsultation reports.',
)]
class BackfillCrisisAlertsCommand extends Command
{
    public function __construct(
        private readonly RapportsIaRepository $rapportRepository,
        private readonly CrisisAlertService $crisisAlertService,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $processed = 0;

        foreach ($this->rapportRepository->findUrgentOrderedByDate() as $rapport) {
            $metadata = $rapport->getMetadata() ?? [];
            $metadata['detected'] = true;
            $metadata['triggered'] = $metadata['crisis_triggered_questions'] ?? [];
            $metadata['immediate'] = (bool) ($metadata['crisis_immediate'] ?? false);

            $this->crisisAlertService->createAlerts($rapport, $metadata);
            $processed++;
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d rapport(s) critique(s) synchronise(s).', $processed));

        return Command::SUCCESS;
    }
}
