<?php

namespace App\Controller;

use App\Entity\EmotionScan;
use App\Entity\Points;
use App\Entity\User;
use App\Repository\EmotionScanRepository;
use App\Repository\PointsRepository;
use App\Service\GamificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class GamificationEmotionController extends AbstractController
{
    #[Route('/gamification/emotion-scanner', name: 'app_gamification_emotion_scanner', methods: ['GET'])]
    public function emotionScanner(EmotionScanRepository $scanRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($user->isPractitioner()) {
            throw $this->createAccessDeniedException('Cette page est reservee aux citoyens.');
        }

        return $this->render('gamification/emotion_scanner.html.twig', [
            'rewardAvailable' => !$scanRepository->hasRewardToday($user),
            'recentScans' => $scanRepository->findRecentByUser($user),
            'scanDays' => $scanRepository->countDistinctScanDays($user),
        ]);
    }

    #[Route('/gamification/emotion-scanner/save', name: 'app_gamification_emotion_scanner_save', methods: ['POST'])]
    public function save(
        Request $request,
        EmotionScanRepository $scanRepository,
        PointsRepository $pointsRepository,
        GamificationService $gamificationService,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();

        if ($user->isPractitioner()) {
            throw $this->createAccessDeniedException('Cette fonctionnalite est reservee aux citoyens.');
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $emotion = strtolower(trim((string) ($data['emotion'] ?? 'neutral')));
        $allowedEmotions = ['happy', 'sad', 'angry', 'neutral', 'fearful', 'surprised', 'tired'];

        if (!in_array($emotion, $allowedEmotions, true)) {
            return $this->json(['success' => false, 'message' => 'Emotion invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $points = max(0, min(20, (int) ($data['points'] ?? 0)));
        $rewardAvailable = !$scanRepository->hasRewardToday($user);
        $awardedPoints = $rewardAvailable ? $points : 0;

        $scan = (new EmotionScan())
            ->setUser($user)
            ->setEmotion($emotion)
            ->setConfidence((float) ($data['confidence'] ?? 0))
            ->setPoints($awardedPoints)
            ->setExercise(substr((string) ($data['exercise'] ?? ''), 0, 1000));

        $entityManager->persist($scan);
        $entityManager->flush();

        $pointsEntry = null;
        if ($awardedPoints > 0) {
            $pointsEntry = $gamificationService->addPoints((int) $user->getId(), $awardedPoints);
        } else {
            $pointsEntry = $pointsRepository->findOneByUserId((int) $user->getId());
        }

        $scanDays = $scanRepository->countDistinctScanDays($user);
        if ($scanDays >= 5) {
            $pointsEntry = $this->grantMoodMasterBadge((int) $user->getId(), $pointsEntry, $pointsRepository, $entityManager);
        }

        $mood = $this->mapEmotionToMood($emotion);
        $adaptation = $gamificationService->getDailyMoodPlan($mood);
        $request->getSession()->set('last_detected_mood', $mood);
        $request->getSession()->set('last_mood_adaptation', $adaptation);

        return $this->json([
            'success' => true,
            'message' => $rewardAvailable ? 'Scan enregistre' : 'Scan enregistre. Les points sont limites a une fois par jour.',
            'points' => $awardedPoints,
            'totalPoints' => $pointsEntry?->getPointsTotaux() ?? 0,
            'moodMasterUnlocked' => $scanDays >= 5,
            'mood' => $mood,
            'adaptation' => $adaptation,
        ]);
    }

    private function mapEmotionToMood(string $emotion): string
    {
        return match ($emotion) {
            'fearful', 'angry' => 'angry',
            'surprised' => 'happy',
            'tired' => 'tired',
            'sad' => 'sad',
            'happy' => 'happy',
            default => 'neutral',
        };
    }

    private function grantMoodMasterBadge(int $userId, ?Points $points, PointsRepository $pointsRepository, EntityManagerInterface $entityManager): Points
    {
        if (!$points instanceof Points) {
            $points = $pointsRepository->findOneByUserId($userId) ?? (new Points())->setUserId($userId);
        }

        $badges = $points->getBadges() ?? [];
        $alreadyUnlocked = array_filter($badges, static fn (array $badge): bool => ($badge['name'] ?? '') === 'Mood Master') !== [];

        if (!$alreadyUnlocked) {
            $badges[] = [
                'name' => 'Mood Master',
                'points' => 0,
                'desc' => '5 scans emotionnels sur 5 jours differents',
                'special' => 'emotion_scanner_5_days',
            ];
            $points->setBadges($badges);
        }

        $entityManager->persist($points);
        $entityManager->flush();

        return $points;
    }
}
