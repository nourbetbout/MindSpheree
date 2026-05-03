<?php

namespace App\Service;

use App\Entity\Defi;
use App\Entity\Exercice;
use App\Entity\MedicalAlert;
use App\Entity\User;
use App\Repository\MedicalAlertRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Notifier\Notification\Notification as SymfonyNotification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;

class MedicalAlertService
{
    private const TYPE_INACTIVITY_EXERCISE = 'INACTIVITY_EXERCISE';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MedicalAlertRepository $medicalAlertRepository,
        private readonly UserRepository $userRepository,
        private readonly NotifierInterface $notifier,
    ) {
    }

    /**
     * @return MedicalAlert[]
     */
    public function checkPatientInactivity(User $patient): array
    {
        $days = $this->getDaysWithoutGamificationActivity($patient);
        $severity = $this->resolveSeverity($days);

        if ($severity === null || $this->medicalAlertRepository->hasAlertToday($patient, self::TYPE_INACTIVITY_EXERCISE)) {
            return [];
        }

        $createdAlerts = [];

        foreach ($this->userRepository->findPractitionersLinkedToPatient($patient) as $doctor) {
            $createdAlerts[] = $this->createMedicalAlert(
                $patient,
                $doctor,
                self::TYPE_INACTIVITY_EXERCISE,
                $severity,
                'Inactivite gamification patient',
                sprintf('%s n a pas realise d activite gamification depuis %d jours.', $patient->getNom() ?? 'Le patient', $days)
            );
        }

        $this->entityManager->flush();

        return $createdAlerts;
    }

    public function createMedicalAlert(
        User $patient,
        User $doctor,
        string $type,
        string $severity,
        string $title,
        string $message
    ): MedicalAlert {
        $activeAlert = $this->medicalAlertRepository->findActiveAlert($patient, $type);

        if ($activeAlert instanceof MedicalAlert && $activeAlert->getDoctor()?->getId() === $doctor->getId()) {
            return $activeAlert;
        }

        $alert = (new MedicalAlert())
            ->setPatient($patient)
            ->setDoctor($doctor)
            ->setType($type)
            ->setSeverity($severity)
            ->setTitle($title)
            ->setMessage($message)
            ->setStatus(MedicalAlert::STATUS_UNREAD);

        $this->entityManager->persist($alert);
        $this->notifyDoctor($alert);

        return $alert;
    }

    public function notifyDoctor(MedicalAlert $alert): void
    {
        $doctorEmail = $alert->getDoctor()?->getEmail();

        if (!$doctorEmail) {
            return;
        }

        try {
            $this->notifier->send(
                (new SymfonyNotification($alert->getTitle() ?? 'Alerte medicale', ['email']))
                    ->content($alert->getMessage() ?? ''),
                new Recipient($doctorEmail)
            );
        } catch (\Throwable) {
        }
    }

    public function markAsRead(MedicalAlert $alert): MedicalAlert
    {
        if ($alert->getStatus() === MedicalAlert::STATUS_UNREAD) {
            $alert->setStatus(MedicalAlert::STATUS_READ);
        }

        $alert->setReadAt($alert->getReadAt() ?? new \DateTime());
        $this->entityManager->flush();

        return $alert;
    }

    public function resolveAlert(MedicalAlert $alert): MedicalAlert
    {
        $alert->setStatus(MedicalAlert::STATUS_RESOLVED);
        $alert->setReadAt($alert->getReadAt() ?? new \DateTime());
        $this->entityManager->flush();

        return $alert;
    }

    private function getDaysWithoutGamificationActivity(User $patient): int
    {
        $exerciseCount = (int) $this->entityManager->getRepository(Exercice::class)->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.userId = :userId')
            ->setParameter('userId', $patient->getId())
            ->getQuery()
            ->getSingleScalarResult();

        if ($exerciseCount > 0) {
            return 0;
        }

        $latestDefi = $this->entityManager->getRepository(Defi::class)->createQueryBuilder('d')
            ->andWhere('d.userId = :userId')
            ->setParameter('userId', $patient->getId())
            ->orderBy('d.date', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $latestDate = $latestDefi instanceof Defi ? $latestDefi->getDate() : $patient->getCreatedAt();

        if (!$latestDate instanceof \DateTimeInterface) {
            return 0;
        }

        return (int) $latestDate->diff(new \DateTime())->format('%a');
    }

    private function resolveSeverity(int $days): ?string
    {
        if ($days >= 5) {
            return 'CRITICAL';
        }

        if ($days >= 3) {
            return 'HIGH';
        }

        if ($days >= 2) {
            return 'MEDIUM';
        }

        return null;
    }
}
