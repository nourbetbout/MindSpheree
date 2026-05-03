<?php

namespace App\Service;

use Symfony\Component\Filesystem\Filesystem;

class AiQuizCatalog
{
    private const STORAGE_FILE = 'var/data/ai_quizzes.json';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $quizzes = $this->load();
        usort($quizzes, static fn (array $left, array $right): int => ((int) $left['id']) <=> ((int) $right['id']));

        return $quizzes;
    }

    /**
     * @return array<string, int>
     */
    public function choices(): array
    {
        $choices = [];

        foreach ($this->all() as $quiz) {
            if (($quiz['active'] ?? true) === true) {
                $choices[$quiz['label']] = (int) $quiz['id'];
            }
        }

        return $choices;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function byId(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        foreach ($this->load() as $quiz) {
            if ((int) $quiz['id'] === $id) {
                return $quiz;
            }
        }

        return null;
    }

    /**
     * @return string[]
     */
    public function requiredFieldsFor(?int $id): array
    {
        $quiz = $this->byId($id);
        if ($quiz === null) {
            return [];
        }

        $required = [];
        foreach ($quiz['questions'] ?? [] as $question) {
            if (($question['required'] ?? false) === true) {
                $required[] = (string) $question['key'];
            }
        }

        return $required;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): array
    {
        $quizzes = $this->load();
        $nextId = max(array_map(static fn (array $quiz): int => (int) $quiz['id'], $quizzes)) + 1;
        $quiz = $this->normalizeQuiz($data, $nextId);
        $quizzes[] = $quiz;
        $this->save($quizzes);

        return $quiz;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): array
    {
        $quizzes = $this->load();

        foreach ($quizzes as $index => $quiz) {
            if ((int) $quiz['id'] === $id) {
                $quizzes[$index] = $this->normalizeQuiz($data, $id);
                $this->save($quizzes);

                return $quizzes[$index];
            }
        }

        throw new \RuntimeException('Quiz introuvable.');
    }

    public function delete(int $id): void
    {
        $this->save(array_values(array_filter(
            $this->load(),
            static fn (array $quiz): bool => (int) $quiz['id'] !== $id
        )));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function load(): array
    {
        $path = $this->getStoragePath();
        $filesystem = new Filesystem();

        if (!$filesystem->exists($path)) {
            $filesystem->mkdir(dirname($path));
            $filesystem->dumpFile($path, json_encode($this->defaultQuizzes(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        $decoded = is_array($decoded) ? $decoded : [];
        $defaults = $this->defaultQuizzes();
        $defaultKeys = array_map(static fn (array $quiz): string => (string) $quiz['key'], $defaults);
        $quizzes = [];
        $seenKeys = [];

        foreach ($defaults as $defaultQuiz) {
            $stored = null;
            foreach ($decoded as $candidate) {
                if (is_array($candidate) && (string) ($candidate['key'] ?? '') === (string) $defaultQuiz['key']) {
                    $stored = $candidate;
                    break;
                }
            }

            $quiz = $this->normalizeQuiz(array_merge($stored ?? [], $defaultQuiz), (int) $defaultQuiz['id']);
            $quizzes[] = $quiz;
            $seenKeys[] = (string) $quiz['key'];
        }

        $this->save($quizzes);

        return $quizzes;
    }

    /**
     * @param array<int, array<string, mixed>> $quizzes
     */
    private function save(array $quizzes): void
    {
        $filesystem = new Filesystem();
        $path = $this->getStoragePath();
        $filesystem->mkdir(dirname($path));
        $filesystem->dumpFile($path, json_encode(array_values($quizzes), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<string, mixed> $quiz
     *
     * @return array<string, mixed>
     */
    private function normalizeQuiz(array $quiz, int $id): array
    {
        $scoringProfile = (string) ($quiz['scoring_profile'] ?? 'generic');
        $questions = [];
        foreach (($quiz['questions'] ?? []) as $question) {
            if (!is_array($question) || empty($question['key']) || empty($question['label'])) {
                continue;
            }

            $questions[] = [
                'key' => (string) $question['key'],
                'label' => (string) $question['label'],
                'type' => 'choice',
                'required' => false,
                'help' => (string) ($question['help'] ?? ''),
                'placeholder' => '',
                'risk_direction' => 'higher_is_risk',
                'weight' => 1.0,
                'choices' => $this->answerScale($scoringProfile),
            ];
        }

        return [
            'id' => $id,
            'key' => (string) ($quiz['key'] ?? 'quiz_'.$id),
            'label' => (string) ($quiz['label'] ?? 'Quiz '.$id),
            'description' => (string) ($quiz['description'] ?? ''),
            'active' => (bool) ($quiz['active'] ?? true),
            'scoring_profile' => $scoringProfile,
            'icon' => (string) ($quiz['icon'] ?? 'clipboard-list'),
            'estimated_duration' => (string) ($quiz['estimated_duration'] ?? $this->durationFor(count($questions))),
            'questions' => $questions,
        ];
    }

    /**
     * @return array<int, array{label: string, value: int|string}>
     */
    private function answerScale(string $scoringProfile = 'generic'): array
    {
        if ($scoringProfile === 'urgent') {
            return [
                ['label' => 'Jamais', 'value' => 0],
                ['label' => 'Quelques jours', 'value' => 1],
                ['label' => 'Souvent', 'value' => 2],
                ['label' => 'Maintenant / Tres fortement', 'value' => 3],
                ['label' => 'Je ne sais pas', 'value' => '__unknown'],
            ];
        }

        return [
            ['label' => 'Jamais', 'value' => 0],
            ['label' => 'Quelques jours', 'value' => 1],
            ['label' => 'Plus de la moitie des jours', 'value' => 2],
            ['label' => 'Presque tous les jours', 'value' => 3],
            ['label' => 'Je ne sais pas', 'value' => '__unknown'],
        ];
    }

    private function durationFor(int $questionsCount): string
    {
        return match ($questionsCount) {
            7 => '5 min',
            6 => '4 min',
            5 => '3 min',
            3 => '2 min',
            default => max(2, (int) ceil($questionsCount * 0.55)).' min',
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultQuizzes(): array
    {
        return [
            $this->quiz(1, 'mood_motivation', 'Humeur & motivation', 'Comprendre le moral, l energie et la motivation quotidienne.', 'heart-pulse', 'mood_18', [
                'Au cours des 2 dernieres semaines, avez-vous ressenti une baisse de moral ?',
                'Avez-vous perdu l interet ou le plaisir pour des activites habituelles ?',
                'Vous etes-vous senti(e) fatigue(e) ou sans energie ?',
                'Avez-vous eu des difficultes a vous concentrer ?',
                'Vous etes-vous senti(e) inutile, coupable ou decourage(e) ?',
                'Votre humeur a-t-elle affecte votre travail, vos etudes ou vos relations ?',
            ]),
            $this->quiz(2, 'stress_anxiety', 'Stress & anxiete', 'Evaluer la tension mentale, les inquietudes et les signes d anxiete.', 'activity', 'stress_21', [
                'Au cours des 2 dernieres semaines, vous etes-vous senti(e) nerveux(se), anxieux(se) ou tendu(e) ?',
                'Avez-vous eu du mal a controler vos inquietudes ?',
                'Vous etes-vous inquiete(e) excessivement pour differentes choses ?',
                'Avez-vous eu du mal a vous detendre ?',
                'Vous etes-vous senti(e) facilement irritable ?',
                'Avez-vous eu peur qu un evenement negatif arrive ?',
                'Avez-vous ressenti des symptomes physiques comme coeur rapide, respiration difficile ou tremblements ?',
            ]),
            $this->quiz(3, 'sleep_fatigue', 'Sommeil & fatigue', 'Explorer la qualite du sommeil, la fatigue et la recuperation.', 'moon', 'sleep_15', [
                'Avez-vous eu des difficultes a vous endormir ?',
                'Vous etes-vous reveille(e) plusieurs fois pendant la nuit ?',
                'Vous etes-vous reveille(e) fatigue(e) malgre le sommeil ?',
                'Avez-vous ressenti une somnolence pendant la journee ?',
                'Votre sommeil a-t-il affecte votre humeur ou votre concentration ?',
            ]),
            $this->quiz(4, 'burnout_workload', 'Epuisement professionnel', 'Reperer la surcharge, la fatigue cognitive et la distance emotionnelle.', 'briefcase-medical', 'burnout_18', [
                'Vous etes-vous senti(e) emotionnellement epuise(e) par votre travail ou vos etudes ?',
                'Avez-vous ressenti une baisse de motivation face a vos responsabilites ?',
                'Avez-vous eu du mal a recuperer apres une journee chargee ?',
                'Vous etes-vous senti(e) moins efficace ou moins productif(ve) ?',
                'Avez-vous ressenti une distance emotionnelle envers les autres ?',
                'Avez-vous pense que vous ne pouviez plus continuer au meme rythme ?',
            ]),
            $this->quiz(5, 'emotion_regulation', 'Regulation emotionnelle', 'Comprendre les reactions emotionnelles et les strategies d apaisement.', 'waves', 'emotion_15', [
                'Avez-vous eu du mal a identifier ce que vous ressentiez ?',
                'Vos emotions vous ont-elles semble difficiles a controler ?',
                'Avez-vous reagi plus fortement que d habitude a certaines situations ?',
                'Avez-vous utilise des strategies pour vous calmer comme respiration, marche ou parler a quelqu un ?',
                'Apres une emotion forte, avez-vous eu du mal a retrouver votre calme ?',
            ]),
            $this->quiz(6, 'urgent_situation', 'Situation urgente', 'Identifier les signaux de detresse necessitant une aide rapide.', 'alert-triangle', 'urgent', [
                'Avez-vous eu des pensees de vous faire du mal ?',
                'Avez-vous pense que votre vie ne valait plus la peine d etre vecue ?',
                'Avez-vous eu l impression de ne plus pouvoir faire face a la situation ?',
                'Avez-vous besoin d une aide immediate ou urgente ?',
                'Vous sentez-vous actuellement en danger ?',
            ]),
        ];
    }

    /**
     * @param list<string> $questions
     *
     * @return array<string, mixed>
     */
    private function quiz(int $id, string $key, string $label, string $description, string $icon, string $scoringProfile, array $questions): array
    {
        return [
            'id' => $id,
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'active' => true,
            'scoring_profile' => $scoringProfile,
            'icon' => $icon,
            'estimated_duration' => $this->durationFor(count($questions)),
            'questions' => array_map(
                static fn (string $question, int $index): array => [
                    'key' => $key.'_q'.($index + 1),
                    'label' => $question,
                    'type' => 'choice',
                    'required' => false,
                    'help' => '',
                    'risk_direction' => 'higher_is_risk',
                    'weight' => 1,
                ],
                $questions,
                array_keys($questions)
            ),
        ];
    }

    private function getStoragePath(): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.self::STORAGE_FILE;
    }
}
