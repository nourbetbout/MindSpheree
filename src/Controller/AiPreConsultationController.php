<?php

namespace App\Controller;

use App\Entity\Consultation;
use App\Entity\Historique;
use App\Entity\RapportsIa;
use App\Entity\ReponsesUser;
use App\Entity\User;
use App\Form\AiQuizType;
use App\Form\PreConsultationQuestionnaireType;
use App\Repository\RapportsIaRepository;
use App\Repository\UserRepository;
use App\Service\AiAnalysisService;
use App\Service\AiQuizCatalog;
use App\Service\CrisisAlertService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

#[Route('/ai-preconsultation')]
#[IsGranted('ROLE_USER')]
class AiPreConsultationController extends AbstractController
{
    #[Route('/questionnaire', name: 'app_ai_questionnaire', methods: ['GET', 'POST'])]
    public function questionnaire(
        Request $request,
        EntityManagerInterface $entityManager,
        AiAnalysisService $aiService,
        AiQuizCatalog $quizCatalog,
        CrisisAlertService $crisisAlertService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $reponsesUser = new ReponsesUser();
        $reponsesUser->setUser($user);
        $reponsesUser->setDate(new \DateTime());

        $form = $this->createForm(PreConsultationQuestionnaireType::class, $reponsesUser);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $theme = $quizCatalog->byId($reponsesUser->getQuestionnaireId());

            if ($theme === null) {
                $form->get('questionnaireId')->addError(new FormError('Veuillez choisir un theme de quiz.'));
            } else {
                foreach ($this->validateThemeResponses($theme, $reponsesUser->getReponses() ?? []) as $error) {
                    $form->addError(new FormError($error));
                }
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $theme = $quizCatalog->byId($reponsesUser->getQuestionnaireId());
            $responses = $reponsesUser->getReponses() ?? [];
            $allowedKeys = array_map(static fn (array $question): string => (string) $question['key'], $theme['questions'] ?? []);
            $responses = array_intersect_key($responses, array_flip($allowedKeys));
            foreach ($responses as $key => $value) {
                if ($value === '__unknown' || $value === '') {
                    $responses[$key] = null;
                } elseif (is_numeric($value)) {
                    $responses[$key] = max(0, min(3, (int) $value));
                }
            }
            $responses['_theme_key'] = $theme['key'];
            $responses['_theme_label'] = $theme['label'];
            $reponsesUser->setReponses($responses);

            try {
                $aiReport = $aiService->generateReport($user, $reponsesUser);
            } catch (\RuntimeException $exception) {
                $form->addError(new FormError($exception->getMessage()));
                $this->addFlash('error', $exception->getMessage());

                return $this->render('ai_preconsultation/questionnaire.html.twig', [
                    'form' => $form->createView(),
                    'themeDefinitions' => $quizCatalog->all(),
                ]);
            }

            $entityManager->persist($reponsesUser);
            $entityManager->persist($aiReport);

            $consultation = new Consultation();
            $consultation->setUser($user);
            $consultation->setType('Pre-consultation IA');
            $consultation->setDate(new \DateTime());
            $consultation->setNotes($aiReport->getResume());
            $consultation->setRapportIA($aiReport);
            $entityManager->persist($consultation);

            $historique = new Historique();
            $historique->setUser($user);
            $historique->setDate(new \DateTime());
            $historique->setTypeActivite('Pre-consultation IA');
            $metadata = $aiReport->getMetadata() ?? [];
            $historique->setResultat(sprintf(
                'Theme: %s | Score: %d/%d | Niveau: %s | %s',
                $theme['label'],
                $aiReport->getScoreRisque(),
                (int) ($metadata['max_score'] ?? 0),
                (string) ($metadata['severity'] ?? 'Non estime'),
                $aiReport->getRecommandations()
            ));
            $entityManager->persist($historique);

            $entityManager->flush();

            $metadata = $aiReport->getMetadata() ?? [];
            if (($metadata['crisis_detected'] ?? false) === true || in_array(($metadata['risk_level'] ?? null), [RapportsIa::RISK_HIGH, RapportsIa::RISK_CRITICAL], true)) {
                $crisisAlertService->createAlerts($aiReport, $metadata);
                $entityManager->flush();

                $this->addFlash('warning', 'Vos réponses indiquent des éléments à examiner rapidement par un professionnel.');
            }

            $this->addFlash('success', 'Questionnaire analyse avec succes. Votre rapport IA est pret.');

            return $this->redirectToRoute('app_ai_rapport', ['id' => $aiReport->getId()]);
        }

        return $this->render('ai_preconsultation/questionnaire.html.twig', [
            'form' => $form->createView(),
            'themeDefinitions' => $quizCatalog->all(),
        ]);
    }

    #[Route('/api/quizzes', name: 'api_ai_quizzes', methods: ['GET'])]
    public function apiQuizzes(AiQuizCatalog $quizCatalog): JsonResponse
    {
        $quizzes = array_values(array_filter(
            $quizCatalog->all(),
            static fn (array $quiz): bool => ($quiz['active'] ?? true) === true
        ));

        return $this->json([
            'items' => array_map(static fn (array $quiz): array => [
                'id' => $quiz['id'],
                'key' => $quiz['key'],
                'label' => $quiz['label'],
                'description' => $quiz['description'],
                'scoring_profile' => $quiz['scoring_profile'],
                'icon' => $quiz['icon'] ?? 'clipboard-list',
                'estimated_duration' => $quiz['estimated_duration'] ?? null,
                'questions_count' => count($quiz['questions'] ?? []),
            ], $quizzes),
        ]);
    }

    #[Route('/api/quizzes/{id}', name: 'api_ai_quiz_show', methods: ['GET'])]
    public function apiQuiz(int $id, AiQuizCatalog $quizCatalog): JsonResponse
    {
        $quiz = $quizCatalog->byId($id);
        if ($quiz === null || ($quiz['active'] ?? true) !== true) {
            return $this->json(['error' => 'Quiz introuvable.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($quiz);
    }

    #[Route('/quiz-management', name: 'app_ai_quiz_management', methods: ['GET'])]
    public function quizManagement(AiQuizCatalog $quizCatalog): Response
    {
        $this->denyAccessUnlessGrantedAnyPractitionerOrAdmin();

        return $this->render('ai_preconsultation/quiz_management.html.twig', [
            'quizzes' => $quizCatalog->all(),
        ]);
    }

    #[Route('/quiz-management/new', name: 'app_ai_quiz_new', methods: ['GET', 'POST'])]
    public function quizNew(Request $request, AiQuizCatalog $quizCatalog): Response
    {
        $this->denyAccessUnlessGrantedAnyPractitionerOrAdmin();

        $initialData = [
            'key' => '',
            'label' => '',
            'description' => '',
            'scoring_profile' => 'generic',
            'active' => true,
        ];

        $form = $this->createForm(AiQuizType::class, $initialData);
        $form->get('questions_json')->setData($this->getQuizJsonTemplate());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $quizPayload = $this->buildQuizPayloadFromForm($form->getData(), (string) $form->get('questions_json')->getData(), $form, $quizCatalog);

            if ($quizPayload !== null) {
                $quizCatalog->create($quizPayload);
                $this->addFlash('success', 'Quiz IA cree avec succes.');

                return $this->redirectToRoute('app_ai_quiz_management');
            }
        }

        return $this->render('ai_preconsultation/quiz_form.html.twig', [
            'form' => $form->createView(),
            'pageTitle' => 'Nouveau quiz IA',
            'isEdit' => false,
        ]);
    }

    #[Route('/quiz-management/{id}/edit', name: 'app_ai_quiz_edit', methods: ['GET', 'POST'])]
    public function quizEdit(int $id, Request $request, AiQuizCatalog $quizCatalog): Response
    {
        $this->denyAccessUnlessGrantedAnyPractitionerOrAdmin();

        $quiz = $quizCatalog->byId($id);
        if ($quiz === null) {
            throw $this->createNotFoundException('Quiz introuvable.');
        }

        $form = $this->createForm(AiQuizType::class, [
            'key' => $quiz['key'],
            'label' => $quiz['label'],
            'description' => $quiz['description'],
            'scoring_profile' => $quiz['scoring_profile'],
            'active' => $quiz['active'],
        ]);
        $form->get('questions_json')->setData(json_encode($quiz['questions'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $quizPayload = $this->buildQuizPayloadFromForm($form->getData(), (string) $form->get('questions_json')->getData(), $form, $quizCatalog, $id);

            if ($quizPayload !== null) {
                $quizCatalog->update($id, $quizPayload);
                $this->addFlash('success', 'Quiz IA mis a jour.');

                return $this->redirectToRoute('app_ai_quiz_management');
            }
        }

        return $this->render('ai_preconsultation/quiz_form.html.twig', [
            'form' => $form->createView(),
            'pageTitle' => 'Modifier le quiz IA',
            'isEdit' => true,
        ]);
    }

    #[Route('/quiz-management/{id}/delete', name: 'app_ai_quiz_delete', methods: ['POST'])]
    public function quizDelete(int $id, Request $request, AiQuizCatalog $quizCatalog): Response
    {
        $this->denyAccessUnlessGrantedAnyPractitionerOrAdmin();

        if ($this->isCsrfTokenValid('delete_ai_quiz_'.$id, (string) $request->request->get('_token'))) {
            $quizCatalog->delete($id);
            $this->addFlash('success', 'Quiz IA supprime.');
        }

        return $this->redirectToRoute('app_ai_quiz_management');
    }

    #[Route('/rapport/{id}', name: 'app_ai_rapport', methods: ['GET'])]
    public function showRapport(
        RapportsIa $rapport,
        UserRepository $userRepository,
        ChartBuilderInterface $chartBuilder,
    ): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $canViewOwnReport = $rapport->getUser()?->getId() === $user->getId();
        $canViewLinkedPatientReport = false;

        if ($user->isPractitioner()) {
            foreach ($userRepository->findPatientsLinkedToPractitioner($user) as $patient) {
                if ($patient->getId() === $rapport->getUser()?->getId()) {
                    $canViewLinkedPatientReport = true;
                    break;
                }
            }
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            $canViewLinkedPatientReport = true;
        }

        if ($user->isPractitioner() && $rapport->isCrisisDetected()) {
            $canViewLinkedPatientReport = true;
        }

        if (!$canViewOwnReport && !$canViewLinkedPatientReport) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('ai_preconsultation/rapport.html.twig', [
            'rapport' => $rapport,
            'isPractitionerView' => $user->isPractitioner() || $this->isGranted('ROLE_ADMIN'),
            'riskChart' => $this->buildRiskChart($chartBuilder, (int) (($rapport->getMetadata()['risk_percent'] ?? null) ?? $rapport->getScoreRisque() ?? 0)),
        ]);
    }

    #[Route('/rapport/{id}/doctor-review', name: 'app_ai_rapport_doctor_review', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function doctorReview(
        RapportsIa $rapport,
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $canViewLinkedPatientReport = false;

        foreach ($userRepository->findPatientsLinkedToPractitioner($user) as $patient) {
            if ($patient->getId() === $rapport->getUser()?->getId()) {
                $canViewLinkedPatientReport = true;
                break;
            }
        }

        if ($this->isGranted('ROLE_ADMIN') || ($user->isPractitioner() && $rapport->isCrisisDetected())) {
            $canViewLinkedPatientReport = true;
        }

        if (!$canViewLinkedPatientReport) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('doctor_review_'.$rapport->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_ai_rapport', ['id' => $rapport->getId()]);
        }

        $action = (string) $request->request->get('action', 'note');
        $note = trim((string) $request->request->get('doctor_note', ''));

        if ($note !== '') {
            $rapport->setDoctorNote($note);
            $this->addFlash('success', 'Note ajoutee au rapport.');
        }

        if ($action === 'validate') {
            $rapport->setValidatedByDoctor(true);
            $rapport->setStatus(RapportsIa::STATUS_REVIEWED);
            $rapport->setReviewedAt(new \DateTime());
            $this->addFlash('success', 'Rapport valide par le praticien.');
        }

        if ($action === 'reviewed') {
            $rapport->setStatus(RapportsIa::STATUS_REVIEWED);
            $rapport->setReviewedAt(new \DateTime());
            $this->addFlash('success', 'Cas marque comme examine.');
        }

        if ($action === 'schedule') {
            $this->addFlash('success', 'Action de planification prise en compte. Creez le rendez-vous depuis votre agenda praticien.');
        }

        $entityManager->flush();

        return $this->redirectToRoute('app_ai_rapport', ['id' => $rapport->getId()]);
    }

    #[Route('/historique', name: 'app_ai_historique', methods: ['GET'])]
    public function historique(RapportsIaRepository $rapportRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('ai_preconsultation/historique.html.twig', [
            'rapports' => $rapportRepository->findByUserOrderedByDate($user),
        ]);
    }

    #[Route('/praticien/rapports', name: 'app_ai_praticien_rapports', methods: ['GET'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function practitionerReports(
        RapportsIaRepository $rapportRepository,
        UserRepository $userRepository
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $patients = $userRepository->findPatientsLinkedToPractitioner($user);
        $rapports = $rapportRepository->findByUsersOrderedByDate($patients);
        $urgentCases = $user->getRole()?->getName() === 'PSYCHIATRE'
            ? $rapportRepository->findUrgentOrderedByDate()
            : $rapportRepository->findUrgentByUsersOrderedByDate($patients);

        return $this->render('ai_preconsultation/praticien_rapports.html.twig', [
            'rapports' => $rapports,
            'urgentCases' => $urgentCases,
            'patientsCount' => count($patients),
        ]);
    }

    #[Route('/dashboard-stats', name: 'app_ai_dashboard_stats', methods: ['GET'])]
    public function dashboardStats(RapportsIaRepository $rapportRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('ai_preconsultation/dashboard_stats.html.twig', [
            'latestRapport' => $rapportRepository->findLatestByUser($user),
            'riskTrend' => $this->calculateRiskTrend($user, $rapportRepository),
        ]);
    }

    private function calculateRiskTrend(User $user, RapportsIaRepository $rapportRepository): array
    {
        $trend = [];

        foreach (array_reverse($rapportRepository->findByUserOrderedByDate($user)) as $rapport) {
            $trend[] = [
                'date' => $rapport->getDate()->format('d/m'),
                'score' => $rapport->getScoreRisque(),
            ];
        }

        return $trend;
    }

    private function denyAccessUnlessGrantedAnyPractitionerOrAdmin(): void
    {
        if (!$this->isGranted('ROLE_PRACTITIONER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildQuizPayloadFromForm(array $data, string $questionsJson, \Symfony\Component\Form\FormInterface $form, AiQuizCatalog $quizCatalog, ?int $currentId = null): ?array
    {
        $decoded = json_decode($questionsJson, true);

        if (!is_array($decoded)) {
            $form->get('questions_json')->addError(new FormError('Le JSON des questions est invalide.'));

            return null;
        }

        $key = trim((string) ($data['key'] ?? ''));
        $label = trim((string) ($data['label'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $scoringProfile = (string) ($data['scoring_profile'] ?? 'generic');

        if ($key === '' || !preg_match('/^[a-z0-9_]+$/', $key)) {
            $form->get('key')->addError(new FormError('La cle doit contenir uniquement des minuscules, chiffres et underscores.'));
        }

        foreach ($quizCatalog->all() as $existingQuiz) {
            if ((string) ($existingQuiz['key'] ?? '') === $key && (int) ($existingQuiz['id'] ?? 0) !== $currentId) {
                $form->get('key')->addError(new FormError('Cette cle technique est deja utilisee par un autre quiz.'));
                break;
            }
        }

        if ($label === '') {
            $form->get('label')->addError(new FormError('Le titre du quiz est obligatoire.'));
        }

        if (mb_strlen($description) < 20 || mb_strlen($description) > 280) {
            $form->get('description')->addError(new FormError('La description doit contenir entre 20 et 280 caracteres.'));
        }

        if (!in_array($scoringProfile, ['generic', 'stress', 'sleep', 'mood', 'mood_18', 'stress_21', 'sleep_15', 'burnout_18', 'emotion_15', 'urgent'], true)) {
            $form->get('scoring_profile')->addError(new FormError('Le profil de scoring selectionne est invalide.'));
        }

        if (count($decoded) < 3) {
            $form->get('questions_json')->addError(new FormError('Ajoutez au moins 3 questions pour obtenir un quiz exploitable.'));
        }

        if (count($decoded) > 20) {
            $form->get('questions_json')->addError(new FormError('Un quiz ne doit pas depasser 20 questions pour rester utilisable.'));
        }

        $questionKeys = [];

        foreach ($decoded as $index => $question) {
            if (!is_array($question)) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d est invalide.', $index + 1)));
                continue;
            }

            $questionKey = trim((string) ($question['key'] ?? ''));
            $questionLabel = trim((string) ($question['label'] ?? ''));
            $type = (string) ($question['type'] ?? '');
            $weight = $question['weight'] ?? 1;
            $riskDirection = (string) ($question['risk_direction'] ?? 'higher_is_risk');

            if ($questionKey === '' || !preg_match('/^[a-z0-9_]+$/', $questionKey)) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit avoir une cle technique valide.', $index + 1)));
            } elseif (in_array($questionKey, $questionKeys, true)) {
                $form->get('questions_json')->addError(new FormError(sprintf('La cle "%s" est utilisee plusieurs fois.', $questionKey)));
            } else {
                $questionKeys[] = $questionKey;
            }

            if (mb_strlen($questionLabel) < 8 || mb_strlen($questionLabel) > 220) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit contenir entre 8 et 220 caracteres.', $index + 1)));
            }

            if (!in_array($type, ['choice', 'range'], true)) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit etre de type choix ou curseur.', $index + 1)));
            }

            if (!in_array($riskDirection, ['higher_is_risk', 'lower_is_risk', 'none'], true)) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d a un impact risque invalide.', $index + 1)));
            }

            if (!is_numeric($weight) || (float) $weight < 0 || (float) $weight > 5) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit avoir un poids entre 0 et 5.', $index + 1)));
            }

            if ($type === 'choice' && count($question['choices'] ?? []) < 2) {
                $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit contenir au moins 2 options.', $index + 1)));
            }

            if ($type === 'choice') {
                $choiceLabels = [];
                $choiceValues = [];
                foreach (($question['choices'] ?? []) as $choiceIndex => $choice) {
                    if (!is_array($choice)) {
                        $form->get('questions_json')->addError(new FormError(sprintf('L option %d de la question %d est invalide.', $choiceIndex + 1, $index + 1)));
                        continue;
                    }

                    $choiceLabel = trim((string) ($choice['label'] ?? ''));
                    $choiceValue = $choice['value'] ?? null;

                    if (mb_strlen($choiceLabel) < 2 || mb_strlen($choiceLabel) > 80) {
                        $form->get('questions_json')->addError(new FormError(sprintf('L option %d de la question %d doit contenir entre 2 et 80 caracteres.', $choiceIndex + 1, $index + 1)));
                    } elseif (in_array(mb_strtolower($choiceLabel), $choiceLabels, true)) {
                        $form->get('questions_json')->addError(new FormError(sprintf('La question %d contient une option dupliquee: "%s".', $index + 1, $choiceLabel)));
                    } else {
                        $choiceLabels[] = mb_strtolower($choiceLabel);
                    }

                    if ($choiceValue !== '__unknown' && (filter_var($choiceValue, FILTER_VALIDATE_INT) === false || (int) $choiceValue < 0 || (int) $choiceValue > 10)) {
                        $form->get('questions_json')->addError(new FormError(sprintf('La valeur de l option %d de la question %d doit etre un entier entre 0 et 10, ou "__unknown".', $choiceIndex + 1, $index + 1)));
                    } elseif (in_array((string) $choiceValue, $choiceValues, true)) {
                        $form->get('questions_json')->addError(new FormError(sprintf('La question %d contient deux options avec la meme valeur.', $index + 1)));
                    } else {
                        $choiceValues[] = (string) $choiceValue;
                    }
                }
            }

            if ($type === 'range') {
                $min = $question['min'] ?? 1;
                $max = $question['max'] ?? 10;

                if (filter_var($min, FILTER_VALIDATE_INT) === false || filter_var($max, FILTER_VALIDATE_INT) === false) {
                    $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit avoir des bornes numeriques entieres.', $index + 1)));
                } elseif ((int) $min < 0 || (int) $max > 10 || (int) $min >= (int) $max) {
                    $form->get('questions_json')->addError(new FormError(sprintf('La question %d doit avoir une valeur min/max entre 0 et 10 avec max superieur a min.', $index + 1)));
                }
            }
        }

        if (!$form->isValid()) {
            return null;
        }

        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'scoring_profile' => $scoringProfile,
            'active' => (bool) ($data['active'] ?? false),
            'questions' => $decoded,
        ];
    }

    /**
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $responses
     *
     * @return string[]
     */
    private function validateThemeResponses(array $theme, array $responses): array
    {
        $errors = [];

        foreach ($theme['questions'] ?? [] as $question) {
            if (!is_array($question)) {
                continue;
            }

            $key = (string) ($question['key'] ?? '');
            $label = (string) ($question['label'] ?? 'Cette question');
            $type = (string) ($question['type'] ?? '');
            $value = $responses[$key] ?? null;

            if (($question['required'] ?? false) === true && ($value === null || $value === '')) {
                $errors[] = sprintf('Veuillez repondre a la question: %s', $label);
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            if ($type === 'range') {
                $min = (int) ($question['min'] ?? 1);
                $max = (int) ($question['max'] ?? 10);
                $numericValue = filter_var($value, FILTER_VALIDATE_INT);

                if ($numericValue === false || $numericValue < $min || $numericValue > $max) {
                    $errors[] = sprintf('La valeur de "%s" doit etre entre %d et %d.', $label, $min, $max);
                }
            }

            if ($type === 'choice') {
                $allowedValues = array_map(static fn (array $choice): string => (string) ($choice['value'] ?? ''), $question['choices'] ?? []);
                if (!in_array((string) $value, $allowedValues, true)) {
                    $errors[] = sprintf('La reponse de "%s" n est pas valide.', $label);
                }
            }

            if ($type === 'textarea' && mb_strlen((string) $value) > 1200) {
                $errors[] = sprintf('La reponse libre de "%s" ne doit pas depasser 1200 caracteres.', $label);
            }
        }

        return array_values(array_unique($errors));
    }

    private function buildRiskChart(ChartBuilderInterface $chartBuilder, int $riskScore): Chart
    {
        $chart = $chartBuilder->createChart(Chart::TYPE_DOUGHNUT);
        $remaining = max(0, 100 - $riskScore);
        $color = $riskScore >= 70 ? '#b91c1c' : ($riskScore >= 40 ? '#d97706' : '#0f766e');

        $chart->setData([
            'labels' => ['Risque estime', 'Marge de stabilite'],
            'datasets' => [[
                'data' => [$riskScore, $remaining],
                'backgroundColor' => [$color, '#e2e8f0'],
                'borderColor' => ['#ffffff', '#ffffff'],
                'borderWidth' => 3,
            ]],
        ]);

        $chart->setOptions([
            'cutout' => '72%',
            'plugins' => [
                'legend' => ['display' => false],
                'tooltip' => ['enabled' => true],
            ],
        ]);

        return $chart;
    }

    private function getQuizJsonTemplate(): string
    {
        return json_encode([
            [
                'key' => 'question_1',
                'label' => 'Votre premiere question',
                'type' => 'choice',
                'required' => true,
                'risk_direction' => 'higher_is_risk',
                'weight' => 1,
                'choices' => [
                    ['label' => 'Jamais', 'value' => 1],
                    ['label' => 'Parfois', 'value' => 3],
                    ['label' => 'Souvent', 'value' => 5],
                ],
            ],
            [
                'key' => 'question_2',
                'label' => 'Un score sur 10',
                'type' => 'range',
                'required' => true,
                'min' => 1,
                'max' => 10,
                'risk_direction' => 'higher_is_risk',
                'weight' => 1,
            ],
            [
                'key' => 'question_3',
                'label' => 'Une frequence clinique observable',
                'type' => 'choice',
                'required' => true,
                'risk_direction' => 'higher_is_risk',
                'weight' => 1,
                'choices' => [
                    ['label' => 'Jamais', 'value' => 0],
                    ['label' => 'Rarement', 'value' => 2],
                    ['label' => 'Parfois', 'value' => 5],
                    ['label' => 'Souvent', 'value' => 8],
                    ['label' => 'Toujours', 'value' => 10],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
