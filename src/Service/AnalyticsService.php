<?php

namespace App\Service;

use App\Entity\RapportsPublics;
use App\Repository\RapportsIaRepository;
use App\Repository\StatsUserRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

class AnalyticsService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StatsUserRepository $statsUserRepository,
        private readonly RapportsIaRepository $rapportsIaRepository,
        private readonly UserRepository $userRepository,
    ) {
    }

    public function generatePublicReport(string $periode = 'mensuel'): RapportsPublics
    {
        $endDate = new \DateTime();
        $startDate = clone $endDate;

        switch ($periode) {
            case 'hebdomadaire':
                $startDate->modify('-7 days');
                break;
            case 'trimestriel':
                $startDate->modify('-90 days');
                break;
            case 'mensuel':
            default:
                $startDate->modify('-30 days');
                break;
        }

        $globalStats = $this->statsUserRepository->getGlobalAverages($startDate, $endDate);
        $demographicStats = $this->statsUserRepository->getDemographicStats();
        $dailyStats = $this->statsUserRepository->getDailyStats($startDate, $endDate);
        $avgRiskScore = $this->rapportsIaRepository->getAverageRiskScore();

        $report = new RapportsPublics();
        $report->setResume($this->buildSummary($periode, $globalStats, $avgRiskScore));
        $report->setTendances([
            'global' => $globalStats,
            'demographique' => $demographicStats,
            'quotidien' => $dailyStats,
            'risque_moyen' => $avgRiskScore,
            'utilisateurs_total' => $this->userRepository->count([]),
        ]);
        $report->setRecommandations($this->buildRecommendations($globalStats, $avgRiskScore));

        return $report;
    }

    private function buildSummary(string $periode, array $globalStats, float $avgRiskScore): string
    {
        return sprintf(
            "Rapport %s du %s\nHumeur moyenne: %s/10\nStress moyen: %s/10\nSommeil moyen: %s/10\nScore de risque moyen: %s/100",
            $periode,
            (new \DateTime())->format('d/m/Y'),
            $globalStats['humeur'] ?? 0,
            $globalStats['stress'] ?? 0,
            $globalStats['sommeil'] ?? 0,
            $avgRiskScore
        );
    }

    private function buildRecommendations(array $globalStats, float $avgRiskScore): string
    {
        $lines = [];

        if (($globalStats['stress'] ?? 0) >= 6) {
            $lines[] = '- Renforcer les conseils de gestion du stress.';
        }

        if (($globalStats['sommeil'] ?? 0) <= 5) {
            $lines[] = '- Sensibiliser aux habitudes favorables au sommeil.';
        }

        if (($globalStats['humeur'] ?? 0) <= 5) {
            $lines[] = '- Encourager un suivi proactif et les activites positives.';
        }

        if ($avgRiskScore >= 50) {
            $lines[] = '- Augmenter la priorisation des cas a risque eleve.';
        }

        if ($lines === []) {
            $lines[] = '- Maintenir les actions de prevention et le suivi regulier.';
        }

        return implode("\n", $lines);
    }
}
