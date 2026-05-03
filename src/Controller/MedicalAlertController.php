<?php

namespace App\Controller;

use App\Entity\MedicalAlert;
use App\Entity\User;
use App\Repository\MedicalAlertRepository;
use App\Repository\UserRepository;
use App\Service\MedicalAlertService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class MedicalAlertController extends AbstractController
{
    #[Route('/api/doctor/alerts', name: 'api_doctor_alerts', methods: ['GET'])]
    public function list(Request $request, UserRepository $userRepository, MedicalAlertRepository $alertRepository): JsonResponse
    {
        $doctor = $this->resolveDoctor((int) $request->query->get('doctorId', 0), $userRepository);

        return $this->json(array_map(
            fn (MedicalAlert $alert): array => $this->serializeAlert($alert),
            $alertRepository->findByDoctor($doctor)
        ));
    }

    #[Route('/api/doctor/alerts/{id}', name: 'api_doctor_alert_show', methods: ['GET'])]
    public function show(MedicalAlert $alert): JsonResponse
    {
        $this->assertDoctorAccess($alert);

        return $this->json($this->serializeAlert($alert));
    }

    #[Route('/api/doctor/alerts/{id}/mark-read', name: 'api_doctor_alert_mark_read', methods: ['POST'])]
    public function markRead(MedicalAlert $alert, MedicalAlertService $alertService): JsonResponse
    {
        $this->assertDoctorAccess($alert);

        return $this->json($this->serializeAlert($alertService->markAsRead($alert)));
    }

    #[Route('/api/doctor/alerts/{id}/resolve', name: 'api_doctor_alert_resolve', methods: ['POST'])]
    public function resolve(MedicalAlert $alert, MedicalAlertService $alertService): JsonResponse
    {
        $this->assertDoctorAccess($alert);

        return $this->json($this->serializeAlert($alertService->resolveAlert($alert)));
    }

    #[Route('/api/gamification/check-inactivity/{userId}', name: 'api_gamification_check_inactivity', methods: ['POST'])]
    public function checkInactivity(int $userId, UserRepository $userRepository, MedicalAlertService $alertService): JsonResponse
    {
        $patient = $userRepository->find($userId);

        if (!$patient instanceof User) {
            throw $this->createNotFoundException('Patient introuvable.');
        }

        return $this->json(array_map(
            fn (MedicalAlert $alert): array => $this->serializeAlert($alert),
            $alertService->checkPatientInactivity($patient)
        ));
    }

    private function resolveDoctor(int $doctorId, UserRepository $userRepository): User
    {
        /** @var User|null $currentUser */
        $currentUser = $this->getUser();

        if (!$currentUser instanceof User) {
            throw $this->createAccessDeniedException('Utilisateur invalide.');
        }

        if ($doctorId <= 0 || !\in_array('ROLE_ADMIN', $currentUser->getRoles(), true)) {
            return $currentUser;
        }

        $doctor = $userRepository->find($doctorId);

        if (!$doctor instanceof User) {
            throw $this->createNotFoundException('Medecin introuvable.');
        }

        return $doctor;
    }

    private function assertDoctorAccess(MedicalAlert $alert): void
    {
        /** @var User|null $currentUser */
        $currentUser = $this->getUser();

        if ($currentUser instanceof User && \in_array('ROLE_ADMIN', $currentUser->getRoles(), true)) {
            return;
        }

        if (!$currentUser instanceof User || $alert->getDoctor()?->getId() !== $currentUser->getId()) {
            throw $this->createAccessDeniedException('Acces refuse.');
        }
    }

    private function serializeAlert(MedicalAlert $alert): array
    {
        return [
            'id' => $alert->getId(),
            'patient' => [
                'id' => $alert->getPatient()?->getId(),
                'nom' => $alert->getPatient()?->getNom(),
            ],
            'doctor' => [
                'id' => $alert->getDoctor()?->getId(),
                'nom' => $alert->getDoctor()?->getNom(),
            ],
            'type' => $alert->getType(),
            'severity' => $alert->getSeverity(),
            'title' => $alert->getTitle(),
            'message' => $alert->getMessage(),
            'status' => $alert->getStatus(),
            'createdAt' => $alert->getCreatedAt()?->format(DATE_ATOM),
            'readAt' => $alert->getReadAt()?->format(DATE_ATOM),
        ];
    }
}
