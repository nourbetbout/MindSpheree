<?php

namespace App\Service;

use App\Entity\Defi;
use App\Entity\Exercice;
use App\Entity\Points;
use App\Repository\PointsRepository;
use Doctrine\ORM\EntityManagerInterface;

class GamificationService
{
    private const BADGES = [
        ['emoji' => 'Start', 'name' => 'Premier Pas', 'points' => 10, 'desc' => 'Debut prometteur'],
        ['emoji' => 'Star', 'name' => '100 Points', 'points' => 100, 'desc' => 'Belle progression'],
        ['emoji' => 'Power', 'name' => 'Champion', 'points' => 500, 'desc' => 'Rythme regulier'],
        ['emoji' => 'Zen', 'name' => 'Maitre Zen', 'points' => 1000, 'desc' => 'Grand engagement'],
        ['emoji' => 'Expert', 'name' => 'Expert', 'points' => 2500, 'desc' => 'Exemple inspirant'],
        ['emoji' => 'Mood', 'name' => 'Mood Master', 'points' => 0, 'desc' => '5 scans emotionnels sur 5 jours differents', 'special' => 'emotion_scanner_5_days'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PointsRepository $pointsRepository,
    ) {
    }

    public function addPoints(int $userId, int $pointsToAdd): Points
    {
        $points = $this->pointsRepository->findOneByUserId($userId);

        if (!$points instanceof Points) {
            $points = new Points();
            $points->setUserId($userId);
            $points->setPointsTotaux(0);
            $points->setBadges([]);
        }

        $existingSpecialBadges = array_values(array_filter(
            $points->getBadges() ?? [],
            static fn (array $badge): bool => isset($badge['special'])
        ));

        $points->setPointsTotaux($points->getPointsTotaux() + max(0, $pointsToAdd));
        $points->setBadges(array_values(array_merge($this->resolveBadges($points->getPointsTotaux()), $existingSpecialBadges)));

        $this->entityManager->persist($points);
        $this->entityManager->flush();

        return $points;
    }

    public function getGlobalStats(): array
    {
        $defis = $this->entityManager->getRepository(Defi::class)->findAll();
        $exercices = $this->entityManager->getRepository(Exercice::class)->findAll();
        $pointsEntries = $this->pointsRepository->findAll();

        $completedChallenges = array_filter(
            $defis,
            static fn (Defi $defi): bool => $defi->getStatut() === 'TERMINE'
        );

        return [
            'totalDefis' => count($defis),
            'totalExercices' => count($exercices),
            'totalPatients' => count($pointsEntries),
            'totalPoints' => array_sum(array_map(static fn (Points $points): int => $points->getPointsTotaux(), $pointsEntries)),
            'defisTermines' => count($completedChallenges),
            'tauxReussite' => count($defis) > 0 ? (int) round(count($completedChallenges) / count($defis) * 100) : 0,
        ];
    }

    public function getAllBadges(): array
    {
        return self::BADGES;
    }

    /**
     * @return array{mood: string, message: string, difficulty: string, bonusPoints: int, recommendedActivity: string, avoidCompetitive: bool}
     */
    public function handleMood(string $mood): array
    {
        return match ($mood) {
            'tired' => [
                'mood' => 'tired',
                'message' => 'Tu sembles fatigué, voici un défi léger',
                'difficulty' => 'reduced',
                'bonusPoints' => 0,
                'recommendedActivity' => 'Activité légère',
                'avoidCompetitive' => true,
            ],
            'sad' => [
                'mood' => 'sad',
                'message' => 'Un jeu relaxant et un petit bonus pour te soutenir.',
                'difficulty' => 'normal',
                'bonusPoints' => 5,
                'recommendedActivity' => 'Jeu relaxant',
                'avoidCompetitive' => false,
            ],
            'happy' => [
                'mood' => 'happy',
                'message' => 'Tu sembles en forme, défi bonus disponible.',
                'difficulty' => 'increased',
                'bonusPoints' => 10,
                'recommendedActivity' => 'Défi motivant',
                'avoidCompetitive' => false,
            ],
            'angry' => [
                'mood' => 'angry',
                'message' => 'Activité calme proposée : respiration ou pause.',
                'difficulty' => 'calm',
                'bonusPoints' => 0,
                'recommendedActivity' => 'Respiration / pause',
                'avoidCompetitive' => true,
            ],
            default => [
                'mood' => 'neutral',
                'message' => 'Comportement normal.',
                'difficulty' => 'normal',
                'bonusPoints' => 0,
                'recommendedActivity' => 'Parcours habituel',
                'avoidCompetitive' => false,
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function getDailyMoodPlan(string $mood): array
    {
        $base = $this->handleMood($mood);

        $plans = [
            'tired' => [
                'label' => 'Fatigue',
                'message' => 'Aujourd hui, on baisse l intensite et on privilegie la recuperation.',
                'recommendedActivity' => 'Recuperation douce',
                'dailyChallenge' => [
                    'title' => 'Defi energie douce',
                    'description' => 'Bois un verre d eau, fais 3 minutes d etirements lents, puis note ton niveau d energie.',
                    'points' => 10,
                ],
                'dailyExercise' => [
                    'title' => 'Respiration 4-4-6',
                    'type' => 'Respiration',
                    'duration' => 4,
                    'instructions' => 'Inspire 4 secondes, garde 4 secondes, expire 6 secondes. Repete calmement.',
                ],
                'recommendedGames' => ['breathing', 'soundscape', 'zen-garden'],
            ],
            'sad' => [
                'label' => 'Tristesse',
                'message' => 'On choisit des activites rassurantes et un petit objectif facile a finir.',
                'recommendedActivity' => 'Soutien emotionnel',
                'dailyChallenge' => [
                    'title' => 'Defi micro-victoire',
                    'description' => 'Choisis une petite action realisable en moins de 5 minutes et termine-la.',
                    'points' => 15,
                ],
                'dailyExercise' => [
                    'title' => 'Journal de gratitude',
                    'type' => 'Gratitude',
                    'duration' => 5,
                    'instructions' => 'Ecris 3 choses simples qui t ont aide aujourd hui, meme petites.',
                ],
                'recommendedGames' => ['soundscape', 'zen-book', 'emotion-hut'],
            ],
            'happy' => [
                'label' => 'Bonne humeur',
                'message' => 'Tu as de l energie: parfait pour un defi un peu plus motivant.',
                'recommendedActivity' => 'Defi motivant',
                'dailyChallenge' => [
                    'title' => 'Defi elan positif',
                    'description' => 'Fais une activite utile puis partage une pensee positive avec quelqu un.',
                    'points' => 20,
                ],
                'dailyExercise' => [
                    'title' => 'Focus 10 minutes',
                    'type' => 'Concentration',
                    'duration' => 10,
                    'instructions' => 'Choisis une tache, coupe les distractions et avance pendant 10 minutes.',
                ],
                'recommendedGames' => ['memory', 'community-garden', 'humeur'],
            ],
            'angry' => [
                'label' => 'Tension',
                'message' => 'Priorite au calme: on evite les defis competitifs et on relache la pression.',
                'recommendedActivity' => 'Respiration / pause',
                'dailyChallenge' => [
                    'title' => 'Defi pause calme',
                    'description' => 'Prends 2 minutes sans ecran, relache les epaules et nomme ce qui te tend.',
                    'points' => 10,
                ],
                'dailyExercise' => [
                    'title' => 'Ancrage 5-4-3-2-1',
                    'type' => 'Ancrage',
                    'duration' => 5,
                    'instructions' => 'Observe 5 choses visibles, 4 sensations, 3 sons, 2 odeurs, 1 respiration lente.',
                ],
                'recommendedGames' => ['breathing', 'mandala', 'zen-garden'],
            ],
            'neutral' => [
                'label' => 'Stable',
                'message' => 'Humeur stable: garde un rythme simple et regulier.',
                'recommendedActivity' => 'Parcours habituel',
                'dailyChallenge' => [
                    'title' => 'Defi routine bien-etre',
                    'description' => 'Complete une petite habitude positive aujourd hui.',
                    'points' => 10,
                ],
                'dailyExercise' => [
                    'title' => 'Check-in emotionnel',
                    'type' => 'Humeur',
                    'duration' => 3,
                    'instructions' => 'Note ton humeur, ton stress et ton energie sur 10.',
                ],
                'recommendedGames' => ['humeur', 'memory', 'zen-book'],
            ],
        ];

        $moodKey = \in_array($mood, ['happy', 'sad', 'tired', 'angry', 'neutral'], true) ? $mood : 'neutral';

        return array_merge($base, $plans[$moodKey]);
    }

    /**
     * @return array<int, array<string, int|string>>
     */
    private function resolveBadges(int $points): array
    {
        $badges = [];

        foreach (self::BADGES as $badge) {
            if (!isset($badge['special']) && $points >= $badge['points']) {
                $badges[] = $badge;
            }
        }

        return $badges;
    }
}
