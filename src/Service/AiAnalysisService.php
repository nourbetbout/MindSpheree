<?php

namespace App\Service;

use App\Entity\Emotion;
use App\Entity\RapportsIa;
use App\Entity\ReponsesUser;
use App\Entity\User;
use App\Repository\EmotionRepository;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AiAnalysisService
{
    public function __construct(
        private readonly EmotionRepository $emotionRepository,
        private readonly HttpClientInterface $httpClient,
        private readonly AiQuizCatalog $quizCatalog,
        private readonly CrisisDetectionService $crisisDetectionService,
        private readonly ?string $hfApiToken = null,
        private readonly string $hfModel = 'Qwen/Qwen2.5-7B-Instruct:hf-inference',
        private readonly ?string $openRouterApiKey = null,
        private readonly string $openRouterModel = 'openrouter/free',
    ) {
    }

    public function generateReport(User $user, ReponsesUser $questionnaire): RapportsIa
    {
        $responses = $this->normalizeResponses($questionnaire->getReponses() ?? []);
        $theme = $this->quizCatalog->byId($questionnaire->getQuestionnaireId());
        $analysis = $this->analyzeResponses($user, $theme, $responses);

        $rapport = new RapportsIa();
        $rapport->setUser($user);
        $rapport->setDate(new \DateTime());
        $rapport->setScoreRisque($analysis['score']);
        $rapport->setResume($analysis['summary']);
        $rapport->setRecommandations($analysis['recommendation']);
        $rapport->setMetadata($analysis);
        $rapport->setRiskLevel((string) ($analysis['risk_level'] ?? RapportsIa::RISK_LOW));
        $rapport->setStatus((string) ($analysis['status'] ?? RapportsIa::STATUS_COMPLETED));
        $rapport->setCrisisDetected((bool) ($analysis['crisis_detected'] ?? false));

        return $rapport;
    }

    public function calculateRiskScore(User $user, ReponsesUser $questionnaire): int
    {
        $theme = $this->quizCatalog->byId($questionnaire->getQuestionnaireId());
        $analysis = $this->analyzeResponses($user, $theme, $this->normalizeResponses($questionnaire->getReponses() ?? []));

        return (int) $analysis['risk_percent'];
    }

    /**
     * @param array<string, mixed>|null $theme
     * @param array<string, mixed> $responses
     *
     * @return array<string, mixed>
     */
    private function analyzeResponses(User $user, ?array $theme, array $responses): array
    {
        $questions = $theme['questions'] ?? [];
        $numericAnswers = [];

        foreach ($questions as $question) {
            if (!is_array($question)) {
                continue;
            }

            $key = (string) ($question['key'] ?? '');
            $value = $responses[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $numericAnswers[$key] = max(0, min(3, (int) $value));
        }

        $score = array_sum($numericAnswers);
        $maxScore = max(0, count($questions) * 3);
        $themeKey = (string) ($theme['key'] ?? '');
        $urgent = $themeKey === 'urgent_situation';
        $crisis = $this->crisisDetectionService->assess($theme, $responses);
        $hasUrgentSignal = $urgent && $this->hasUrgentSignal($numericAnswers);
        $severity = $urgent
            ? $this->severityForUrgent($score, $numericAnswers)
            : $this->severityForMaxScore($score, $maxScore);
        $riskLevel = $this->riskLevelFor($severity, $hasUrgentSignal, (bool) $crisis['detected']);
        $riskPercent = $maxScore > 0 ? (int) round(($score / $maxScore) * 100) : 0;
        if ($hasUrgentSignal) {
            $riskPercent = max($riskPercent, 85);
        }
        if (($crisis['detected'] ?? false) === true) {
            $riskPercent = max($riskPercent, ($crisis['immediate'] ?? false) ? 98 : 90);
        }

        $mainIndicators = $this->buildMainIndicators($theme, $responses);
        $summary = $this->buildSummary($theme, $severity, $riskLevel, $score, $maxScore, $hasUrgentSignal || (bool) $crisis['detected']);

        $status = (($crisis['detected'] ?? false) === true || $riskLevel === RapportsIa::RISK_HIGH || $riskLevel === RapportsIa::RISK_CRITICAL)
            ? RapportsIa::STATUS_URGENT_REVIEW
            : RapportsIa::STATUS_COMPLETED;

        return [
            'theme_key' => $themeKey,
            'theme_label' => (string) ($theme['label'] ?? 'Theme non renseigne'),
            'score' => $score,
            'max_score' => $maxScore,
            'severity' => $severity,
            'risk_level' => $riskLevel,
            'status' => $status,
            'crisis_detected' => (bool) $crisis['detected'],
            'crisis_immediate' => (bool) $crisis['immediate'],
            'crisis_triggered_questions' => $crisis['triggered'],
            'crisis_safety_summary' => $crisis['safety_summary'],
            'risk_percent' => $riskPercent,
            'urgent' => $hasUrgentSignal || (bool) $crisis['detected'],
            'main_indicators' => $mainIndicators,
            'summary' => $summary,
            'recommendation' => $this->buildRecommendation($severity, $riskLevel, $hasUrgentSignal || (bool) $crisis['detected']),
            'suggested_questions' => $this->suggestedQuestions($themeKey),
            'answered_questions' => count($numericAnswers),
            'ignored_questions' => max(0, count($questions) - count($numericAnswers)),
            'recent_emotion_context' => $this->recentEmotionContext($user),
            'safety_message' => ($hasUrgentSignal || (bool) $crisis['detected'])
                ? 'Vos réponses indiquent une détresse importante. Si vous êtes en danger immédiat, contactez les services d urgence locaux ou rendez-vous au service d urgence le plus proche.'
                : null,
        ];
    }

    /**
     * @param array<string, mixed> $responses
     *
     * @return array<string, mixed>
     */
    private function normalizeResponses(array $responses): array
    {
        foreach ($responses as $key => $value) {
            if (!is_string($key) || str_starts_with($key, '_')) {
                continue;
            }

            if ($value === '__unknown' || $value === '') {
                $responses[$key] = null;
                continue;
            }

            if (is_numeric($value)) {
                $responses[$key] = max(0, min(3, (int) $value));
            }
        }

        return $responses;
    }

    /**
     * @param array<string, int> $answers
     */
    private function hasUrgentSignal(array $answers): bool
    {
        foreach ($answers as $value) {
            if ($value >= 2) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, int> $answers
     */
    private function severityForUrgent(int $score, array $answers): string
    {
        if ($this->hasUrgentSignal($answers) || $score >= 4) {
            return 'Eleve';
        }

        if ($score >= 1) {
            return 'Modere';
        }

        return 'Faible';
    }

    private function severityForMaxScore(int $score, int $maxScore): string
    {
        if ($maxScore <= 15) {
            return match (true) {
                $score >= 10 => 'Eleve',
                $score >= 5 => 'Modere',
                default => 'Faible',
            };
        }

        if ($maxScore <= 18) {
            return match (true) {
                $score >= 12 => 'Eleve',
                $score >= 6 => 'Modere',
                default => 'Faible',
            };
        }

        return match (true) {
            $score >= 15 => 'Eleve',
            $score >= 7 => 'Modere',
            default => 'Faible',
        };
    }

    private function riskLevelFor(string $severity, bool $urgentSignal, bool $critical): string
    {
        if ($critical) {
            return RapportsIa::RISK_CRITICAL;
        }

        if ($urgentSignal || $severity === 'Eleve') {
            return RapportsIa::RISK_HIGH;
        }

        if ($severity === 'Modere') {
            return RapportsIa::RISK_MODERATE;
        }

        return RapportsIa::RISK_LOW;
    }

    /**
     * @param array<string, mixed>|null $theme
     * @param array<string, mixed> $responses
     *
     * @return list<string>
     */
    private function buildMainIndicators(?array $theme, array $responses): array
    {
        $indicators = [];

        foreach (($theme['questions'] ?? []) as $question) {
            if (!is_array($question)) {
                continue;
            }

            $key = (string) ($question['key'] ?? '');
            $value = $responses[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }

            if ((int) $value >= 2) {
                $indicators[] = (string) $question['label'];
            }
        }

        if ($indicators === []) {
            $indicators[] = 'Aucun indicateur frequent ou intense n a ete selectionne.';
        }

        return array_slice($indicators, 0, 5);
    }

    /**
     * @param array<string, mixed>|null $theme
     */
    private function buildSummary(?array $theme, string $severity, string $riskLevel, int $score, int $maxScore, bool $urgent): string
    {
        $themeLabel = (string) ($theme['label'] ?? 'Theme non renseigne');

        if ($urgent) {
            return 'Le questionnaire signale une detresse importante sur le theme '.$themeLabel.'. Le rapport doit etre traite comme prioritaire. Cette synthese ne pose aucun diagnostic et sert uniquement a preparer une evaluation professionnelle rapide.';
        }

        return sprintf(
            'Le patient rapporte des elements correspondant au theme %s. Le score obtenu est de %d/%d avec un niveau estime %s et un niveau de risque %s. Cette lecture met en avant la frequence des signes rapportes sans etablir de diagnostic.',
            $themeLabel,
            $score,
            $maxScore,
            $severity,
            $riskLevel
        );
    }

    private function buildRecommendation(string $severity, string $riskLevel, bool $urgent): string
    {
        if ($urgent) {
            return 'Vos reponses indiquent une detresse importante. Si vous etes en danger immediat, contactez les services d urgence locaux ou rendez-vous au service d urgence le plus proche.';
        }

        if ($severity === 'Eleve' || $riskLevel === 'Eleve') {
            return 'Un echange avec un professionnel est recommande rapidement afin de mieux comprendre les signes rapportes et definir un soutien adapte.';
        }

        if ($severity === 'Modere') {
            return 'Un suivi attentif est conseille. Notez les situations qui aggravent ou soulagent les symptomes avant la consultation.';
        }

        return 'Les reponses indiquent peu de signaux frequents. Continuez a observer votre etat et partagez ce resultat si vous consultez.';
    }

    /**
     * @return list<string>
     */
    private function suggestedQuestions(string $themeKey): array
    {
        $common = [
            'Depuis quand ces symptomes sont-ils presents ?',
            'Y a-t-il un evenement declencheur recent ?',
            'Quel est l impact sur le travail, les etudes ou les relations ?',
            'Le patient a-t-il deja consulte pour ces difficultes ?',
        ];

        if ($themeKey === 'urgent_situation') {
            array_unshift($common, 'Le patient est-il actuellement en securite ?');
        }

        return $common;
    }

    /**
     * @return array<string, float|int>
     */
    private function recentEmotionContext(User $user): array
    {
        $recentEmotions = $this->emotionRepository->findRecentByUser($user, 14);
        if ($recentEmotions === []) {
            return ['entries' => 0, 'humeur' => 0, 'stress' => 0, 'sommeil' => 0];
        }

        return [
            'entries' => count($recentEmotions),
            'humeur' => round(array_sum(array_map(static fn (Emotion $emotion): int => $emotion->getHumeur() ?? 0, $recentEmotions)) / count($recentEmotions), 1),
            'stress' => round(array_sum(array_map(static fn (Emotion $emotion): int => $emotion->getStress() ?? 0, $recentEmotions)) / count($recentEmotions), 1),
            'sommeil' => round(array_sum(array_map(static fn (Emotion $emotion): int => $emotion->getSommeil() ?? 0, $recentEmotions)) / count($recentEmotions), 1),
        ];
    }
}
