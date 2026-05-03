<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\MedicalAlertService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:check-patient-inactivity',
    description: 'Check patient gamification inactivity and create medical alerts.',
)]
class CheckPatientInactivityCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly MedicalAlertService $medicalAlertService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $checked = 0;
        $alerts = 0;

        foreach ($this->userRepository->findAll() as $user) {
            if (!$user instanceof User || $user->isPractitioner() || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
                continue;
            }

            $checked++;
            $alerts += count($this->medicalAlertService->checkPatientInactivity($user));
        }

        $io->success(sprintf('%d patient(s) verifies, %d alerte(s) creee(s).', $checked, $alerts));

        return Command::SUCCESS;
    }
}
