<?php

namespace App\Service;

use App\Entity\CrisisAnswer;
use App\Entity\Notification;
use App\Entity\RapportsIa;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;

class CrisisAlertService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MedicalAlertService $medicalAlertService,
    ) {
    }

    /**
     * @param array<string, mixed> $crisis
     */
    public function createAlerts(RapportsIa $rapport, array $crisis): void
    {
        $detected = ($crisis['detected'] ?? $crisis['crisis_detected'] ?? false) === true;
        $requiresReview = $detected || in_array($rapport->getRiskLevel(), [RapportsIa::RISK_HIGH, RapportsIa::RISK_CRITICAL], true);

        if (!$requiresReview || !$rapport->getUser() instanceof User) {
            return;
        }

        $triggeredAnswers = $crisis['triggered'] ?? $crisis['crisis_triggered_questions'] ?? [];

        foreach ($triggeredAnswers as $answer) {
            if (!is_array($answer)) {
                continue;
            }

            $crisisAnswer = (new CrisisAnswer())
                ->setRapport($rapport)
                ->setQuestion((string) ($answer['question'] ?? 'Question critique'))
                ->setAnswerValue(isset($answer['answer']) ? (int) $answer['answer'] : null);
            $this->entityManager->persist($crisisAnswer);
        }

        foreach ($this->resolveRecipients($rapport->getUser()) as $recipient) {
            $actionKey = 'ai_report_'.$rapport->getId();
            if ($rapport->getId() !== null && $this->notificationRepository->existsForUserAndAction($recipient, $actionKey)) {
                continue;
            }

            $notification = (new Notification())
                ->setUser($recipient)
                ->setType($detected ? 'CRISIS_ALERT' : 'HIGH_RISK_ALERT')
                ->setTitle($detected ? 'Nouveau cas critique détecté' : 'Préconsultation IA à examiner')
                ->setMessage(sprintf(
                    '%s Patient: %s. Niveau de risque: %s.',
                    $detected ? 'Nouveau cas critique détecté dans une préconsultation IA.' : 'Un rapport de préconsultation IA nécessite une revue rapide.',
                    $rapport->getUser()->getNom() ?? 'Patient',
                    $rapport->getRiskLevel() ?? RapportsIa::RISK_HIGH
                ))
                ->setChannel('in_app')
                ->setActionKey($actionKey)
                ->setMetadata([
                    'priority' => 'HIGH',
                    'rapportId' => $rapport->getId(),
                    'patientId' => $rapport->getUser()->getId(),
                    'patientName' => $rapport->getUser()->getNom(),
                    'riskLevel' => $rapport->getRiskLevel(),
                    'type' => $detected ? 'CRISIS_ALERT' : 'HIGH_RISK_ALERT',
                    'immediate' => (bool) ($crisis['immediate'] ?? false),
                ]);

            $this->entityManager->persist($notification);

            if ($recipient->isPractitioner()) {
                $this->medicalAlertService->createMedicalAlert(
                    $rapport->getUser(),
                    $recipient,
                    $detected ? 'CRISIS_PRECONSULTATION' : 'HIGH_RISK_PRECONSULTATION',
                    $detected ? 'CRITICAL' : 'HIGH',
                    $detected ? 'Cas critique préconsultation IA' : 'Préconsultation IA à examiner',
                    sprintf(
                        '%s Patient: %s. Ouvrir le rapport IA #%d pour examen.',
                        $detected ? 'Nouveau cas critique détecté dans une préconsultation IA.' : 'Un rapport de préconsultation IA nécessite une revue rapide.',
                        $rapport->getUser()->getNom() ?? 'Patient',
                        $rapport->getId() ?? 0
                    )
                );
            }
        }

        $rapport->setDoctorNotifiedAt(new \DateTime());
    }

    /**
     * @return User[]
     */
    private function resolveRecipients(User $patient): array
    {
        $linkedPractitioners = $this->userRepository->findPractitionersLinkedToPatient($patient);
        if ($linkedPractitioners !== []) {
            return $linkedPractitioners;
        }

        return $this->userRepository->findCrisisFallbackRecipients();
    }
}
