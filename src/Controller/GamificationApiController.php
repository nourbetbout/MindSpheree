<?php

namespace App\Controller;

use App\Entity\Defi;
use App\Entity\Exercice;
use App\Entity\Points;
use App\Entity\User;
use App\Repository\DefiRepository;
use App\Repository\EmotionScanRepository;
use App\Repository\ExerciceRepository;
use App\Repository\PointsRepository;
use App\Repository\UserRepository;
use App\Service\GamificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/gamification')]
#[IsGranted('ROLE_USER')]
class GamificationApiController extends AbstractController
{
    public function __construct(private readonly UserRepository $userRepository)
    {
    }

    #[Route('/defis', name: 'api_defis', methods: ['GET'])]
    public function getDefis(DefiRepository $defiRepository, Request $request, UserRepository $userRepository): JsonResponse
    {
        $userId = $this->resolveRequestedUserId($request);
        $defis = $userId === null ? $this->findVisibleDefis($defiRepository, $userRepository) : $defiRepository->findByUserId($userId);

        $defis = array_map(fn (Defi $defi) => $this->serializeDefi($defi), $defis);

        return $this->json($defis);
    }

    #[Route('/defis', name: 'api_defis_create', methods: ['POST'])]
    public function createDefi(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $userId = $this->resolveTargetUserIdFromPayload($data);

        if (($data['type'] ?? null) === null) {
            return $this->json(['error' => 'Le type du defi est requis.'], 400);
        }

        $defi = new Defi();
        $defi->setUserId($userId);
        $defi->setType((string) $data['type']);
        $defi->setDescription($data['description'] ?? null);
        $defi->setStatut((string) ($data['statut'] ?? 'A_FAIRE'));

        $entityManager->persist($defi);
        $entityManager->flush();

        return $this->json($this->serializeDefi($defi), 201);
    }

    #[Route('/defis/{id}', name: 'api_defis_update', methods: ['PUT'])]
    public function updateDefi(Defi $defi, Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertOwnership($defi->getUserId());
        $data = json_decode($request->getContent(), true) ?? [];

        if (isset($data['type'])) {
            $defi->setType((string) $data['type']);
        }

        if (array_key_exists('description', $data)) {
            $defi->setDescription($data['description']);
        }

        if (isset($data['statut'])) {
            $defi->setStatut((string) $data['statut']);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/defis/{id}', name: 'api_defis_delete', methods: ['DELETE'])]
    public function deleteDefi(Defi $defi, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertOwnership($defi->getUserId());
        $entityManager->remove($defi);
        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/exercices', name: 'api_exercices', methods: ['GET'])]
    public function getExercices(ExerciceRepository $exerciceRepository, Request $request, UserRepository $userRepository): JsonResponse
    {
        $userId = $this->resolveRequestedUserId($request);
        $exercices = $userId === null ? $this->findVisibleExercices($exerciceRepository, $userRepository) : $exerciceRepository->findByUserId($userId);

        $exercices = array_map(fn (Exercice $exercice) => $this->serializeExercice($exercice), $exercices);

        return $this->json($exercices);
    }

    #[Route('/exercices', name: 'api_exercices_create', methods: ['POST'])]
    public function createExercice(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $userId = $this->resolveTargetUserIdFromPayload($data);

        if (($data['nom'] ?? null) === null || ($data['type'] ?? null) === null || ($data['duree'] ?? null) === null) {
            return $this->json(['error' => 'Nom, type et duree sont requis.'], 400);
        }

        $exercice = new Exercice();
        $exercice->setUserId($userId);
        $exercice->setNom((string) $data['nom']);
        $exercice->setType((string) $data['type']);
        $exercice->setDuree((int) $data['duree']);
        $exercice->setInstructions($data['instructions'] ?? null);

        $entityManager->persist($exercice);
        $entityManager->flush();

        return $this->json($this->serializeExercice($exercice), 201);
    }

    #[Route('/exercices/{id}', name: 'api_exercices_update', methods: ['PUT'])]
    public function updateExercice(Exercice $exercice, Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertOwnership($exercice->getUserId());
        $data = json_decode($request->getContent(), true) ?? [];

        if (isset($data['nom'])) {
            $exercice->setNom((string) $data['nom']);
        }

        if (isset($data['type'])) {
            $exercice->setType((string) $data['type']);
        }

        if (isset($data['duree'])) {
            $exercice->setDuree((int) $data['duree']);
        }

        if (array_key_exists('instructions', $data)) {
            $exercice->setInstructions($data['instructions']);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/exercices/{id}', name: 'api_exercices_delete', methods: ['DELETE'])]
    public function deleteExercice(Exercice $exercice, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertOwnership($exercice->getUserId());
        $entityManager->remove($exercice);
        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/points', name: 'api_points', methods: ['GET'])]
    public function getPoints(PointsRepository $pointsRepository, Request $request): JsonResponse
    {
        $userId = $this->resolveRequestedUserId($request);

        if ($userId === null) {
            $points = array_map(fn (Points $entry) => $this->serializePoints($entry), $pointsRepository->findAll());

            return $this->json($points);
        }

        $points = $pointsRepository->findOneByUserId($userId);

        return $this->json($points ? $this->serializePoints($points) : null);
    }

    #[Route('/points/add', name: 'api_points_add', methods: ['POST'])]
    public function addPoints(Request $request, GamificationService $gamificationService): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $pointsToAdd = (int) ($data['points'] ?? 0);
        $points = $gamificationService->addPoints($this->resolveTargetUserIdFromPayload($data), $pointsToAdd);

        return $this->json([
            'success' => true,
            'points' => $points->getPointsTotaux(),
            'badges' => $points->getBadges(),
        ]);
    }

    #[Route('/points', name: 'api_points_create', methods: ['POST'])]
    public function createPoints(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $userId = $this->resolveTargetUserIdFromPayload($data);

        $points = new Points();
        $points->setUserId($userId);
        $points->setPointsTotaux((int) ($data['pointsTotaux'] ?? 0));
        $points->setBadges($data['badges'] ?? []);

        $entityManager->persist($points);
        $entityManager->flush();

        return $this->json($this->serializePoints($points), 201);
    }

    #[Route('/points/{id}', name: 'api_points_update', methods: ['PUT'])]
    public function updatePoints(Points $points, Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertOwnership($points->getUserId());
        $data = json_decode($request->getContent(), true) ?? [];

        if (isset($data['pointsTotaux'])) {
            $points->setPointsTotaux((int) $data['pointsTotaux']);
        }

        if (array_key_exists('badges', $data)) {
            $points->setBadges($data['badges']);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/points/{id}', name: 'api_points_delete', methods: ['DELETE'])]
    public function deletePoints(Points $points, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertOwnership($points->getUserId());
        $entityManager->remove($points);
        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/stats', name: 'api_stats', methods: ['GET'])]
    public function getStats(GamificationService $gamificationService): JsonResponse
    {
        return $this->json($gamificationService->getGlobalStats());
    }

    #[Route('/badges', name: 'api_badges', methods: ['GET'])]
    public function getBadges(GamificationService $gamificationService): JsonResponse
    {
        return $this->json($gamificationService->getAllBadges());
    }

    #[Route('/mood', name: 'api_gamification_mood_save', methods: ['POST'])]
    public function saveMood(Request $request, GamificationService $gamificationService): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $mood = $this->normalizeMood((string) ($data['mood'] ?? 'neutral'));
        $adaptation = $gamificationService->getDailyMoodPlan($mood);
        $pointsAwarded = 0;

        /** @var User|null $user */
        $user = $this->getUser();
        $bonusKey = 'mood_bonus_'.date('Y-m-d').'_'.$mood;

        if ($user instanceof User && !$user->isPractitioner() && $adaptation['bonusPoints'] > 0 && !$request->getSession()->has($bonusKey)) {
            $gamificationService->addPoints((int) $user->getId(), (int) $adaptation['bonusPoints']);
            $request->getSession()->set($bonusKey, true);
            $pointsAwarded = (int) $adaptation['bonusPoints'];
        }

        $request->getSession()->set('last_detected_mood', $mood);
        $request->getSession()->set('last_mood_adaptation', $adaptation);

        return $this->json([
            'success' => true,
            'mood' => $mood,
            'adaptation' => $adaptation,
            'pointsAwarded' => $pointsAwarded,
        ]);
    }

    #[Route('/mood', name: 'api_gamification_mood_current', methods: ['GET'])]
    public function getCurrentMood(Request $request, GamificationService $gamificationService, EmotionScanRepository $scanRepository): JsonResponse
    {
        $sessionMood = $request->getSession()->get('last_detected_mood');
        $mood = $sessionMood !== null ? $this->normalizeMood((string) $sessionMood) : 'neutral';
        $adaptation = $request->getSession()->get('last_mood_adaptation');

        /** @var User|null $user */
        $user = $this->getUser();

        if ($sessionMood === null && $user instanceof User && !$user->isPractitioner()) {
            $scan = $scanRepository->findLatestTodayByUser($user);

            if ($scan !== null) {
                $mood = $this->mapEmotionToMood((string) $scan->getEmotion());
                $adaptation = $gamificationService->getDailyMoodPlan($mood);
                $request->getSession()->set('last_detected_mood', $mood);
                $request->getSession()->set('last_mood_adaptation', $adaptation);
            }
        }

        if (!\is_array($adaptation) || !isset($adaptation['dailyChallenge'], $adaptation['dailyExercise'])) {
            $adaptation = $gamificationService->getDailyMoodPlan($mood);
        }

        return $this->json([
            'success' => true,
            'mood' => $mood,
            'adaptation' => $adaptation,
        ]);
    }

    #[Route('/patients', name: 'api_gamification_patients', methods: ['GET'])]
    public function getPatients(UserRepository $userRepository): JsonResponse
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Utilisateur invalide.');
        }

        $patients = $user->isPractitioner()
            ? $userRepository->findPatientsLinkedToPractitioner($user)
            : [];

        return $this->json(array_map(static fn (User $patient): array => [
            'id' => $patient->getId(),
            'nom' => $patient->getNom(),
        ], $patients));
    }

    private function getCitizenUserId(): int
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if (!$user instanceof User || $user->getId() === null) {
            throw $this->createAccessDeniedException('Utilisateur invalide.');
        }

        if ($user->isPractitioner()) {
            throw $this->createAccessDeniedException('Cette fonctionnalite est reservee aux citoyens.');
        }

        return $user->getId();
    }

    private function assertOwnership(?int $ownerUserId): void
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user instanceof User && \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return;
        }

        if ($user instanceof User && $user->isPractitioner() && $this->isLinkedPatient($user, (int) $ownerUserId)) {
            return;
        }

        if ($ownerUserId !== $this->getCitizenUserId()) {
            throw $this->createAccessDeniedException('Acces refuse.');
        }
    }

    private function resolveRequestedUserId(Request $request): ?int
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user instanceof User && \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $requestedUserId = $request->query->get('userId');

            return $requestedUserId !== null && $requestedUserId !== ''
                ? (int) $requestedUserId
                : null;
        }

        if ($user instanceof User && $user->isPractitioner()) {
            $requestedUserId = $request->query->get('userId');

            if ($requestedUserId === null || $requestedUserId === '') {
                return null;
            }

            $patientId = (int) $requestedUserId;
            if (!$this->isLinkedPatient($user, $patientId)) {
                throw $this->createAccessDeniedException('Patient non lie a ce praticien.');
            }

            return $patientId;
        }

        return $this->getCitizenUserId();
    }

    private function normalizeMood(string $mood): string
    {
        $mood = strtolower(trim($mood));

        return \in_array($mood, ['happy', 'sad', 'tired', 'angry', 'neutral'], true) ? $mood : 'neutral';
    }

    private function mapEmotionToMood(string $emotion): string
    {
        return match (strtolower(trim($emotion))) {
            'fearful', 'angry' => 'angry',
            'surprised' => 'happy',
            'sad' => 'sad',
            'happy' => 'happy',
            default => 'neutral',
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolveTargetUserIdFromPayload(array $data): int
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user instanceof User && \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $targetUserId = $data['userId'] ?? null;

            if ($targetUserId === null || $targetUserId === '') {
                throw $this->createAccessDeniedException('userId est requis pour l admin.');
            }

            return (int) $targetUserId;
        }

        if ($user instanceof User && $user->isPractitioner()) {
            $targetUserId = $data['userId'] ?? null;

            if ($targetUserId === null || $targetUserId === '') {
                throw $this->createAccessDeniedException('userId est requis pour le praticien.');
            }

            $patientId = (int) $targetUserId;
            if (!$this->isLinkedPatient($user, $patientId)) {
                throw $this->createAccessDeniedException('Patient non lie a ce praticien.');
            }

            return $patientId;
        }

        return $this->getCitizenUserId();
    }

    /**
     * @return Defi[]
     */
    private function findVisibleDefis(DefiRepository $defiRepository, UserRepository $userRepository): array
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user instanceof User && $user->isPractitioner()) {
            return array_merge(...array_map(
                static fn (User $patient): array => $defiRepository->findByUserId((int) $patient->getId()),
                $userRepository->findPatientsLinkedToPractitioner($user)
            ));
        }

        return $defiRepository->findAll();
    }

    /**
     * @return Exercice[]
     */
    private function findVisibleExercices(ExerciceRepository $exerciceRepository, UserRepository $userRepository): array
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if ($user instanceof User && $user->isPractitioner()) {
            return array_merge(...array_map(
                static fn (User $patient): array => $exerciceRepository->findByUserId((int) $patient->getId()),
                $userRepository->findPatientsLinkedToPractitioner($user)
            ));
        }

        return $exerciceRepository->findAll();
    }

    private function isLinkedPatient(User $practitioner, int $patientId): bool
    {
        $patients = $this->userRepository->findPatientsLinkedToPractitioner($practitioner);

        foreach ($patients as $patient) {
            if ($patient->getId() === $patientId) {
                return true;
            }
        }

        return false;
    }

    private function serializeDefi(Defi $defi): array
    {
        return [
            'id' => $defi->getId(),
            'userId' => $defi->getUserId(),
            'type' => $defi->getType(),
            'description' => $defi->getDescription(),
            'statut' => $defi->getStatut(),
            'date' => $defi->getDate()?->format(DATE_ATOM),
        ];
    }

    private function serializeExercice(Exercice $exercice): array
    {
        return [
            'id' => $exercice->getId(),
            'userId' => $exercice->getUserId(),
            'nom' => $exercice->getNom(),
            'type' => $exercice->getType(),
            'duree' => $exercice->getDuree(),
            'instructions' => $exercice->getInstructions(),
        ];
    }

    private function serializePoints(Points $points): array
    {
        return [
            'id' => $points->getId(),
            'userId' => $points->getUserId(),
            'pointsTotaux' => $points->getPointsTotaux(),
            'badges' => $points->getBadges() ?? [],
        ];
    }
}
