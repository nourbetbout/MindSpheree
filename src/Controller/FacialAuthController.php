<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuditLoggerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class FacialAuthController extends AbstractController
{
    private const DESCRIPTOR_SIZES = [128, 136];
    private const MATCH_THRESHOLD_FACE_API = 0.58;
    private const MATCH_THRESHOLD_FACE_API_SAMPLE = 0.64;
    private const MATCH_THRESHOLD_LANDMARKS = 0.42;
    private const MATCH_THRESHOLD_LANDMARKS_SAMPLE = 0.52;
    private const ATTEMPT_LIMIT = 8;
    private const ATTEMPT_WINDOW_SECONDS = 600;

    #[Route('/api/face-auth/csrf/{purpose}', name: 'app_face_auth_csrf', methods: ['GET'])]
    public function csrfToken(string $purpose, CsrfTokenManagerInterface $csrfTokenManager): JsonResponse
    {
        $tokenId = match ($purpose) {
            'login' => 'face_login',
            'enroll' => $this->getUser() instanceof User ? 'face_enroll_'.$this->getUser()->getId() : null,
            'delete' => $this->getUser() instanceof User ? 'face_delete_'.$this->getUser()->getId() : null,
            default => null,
        };

        if ($tokenId === null) {
            return $this->json(['success' => false, 'message' => 'Type de jeton invalide.'], Response::HTTP_BAD_REQUEST);
        }

        return $this->json([
            'success' => true,
            'token' => $csrfTokenManager->getToken($tokenId)->getValue(),
        ]);
    }

    #[Route('/api/face-auth/enroll', name: 'app_face_auth_enroll', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function enroll(Request $request, EntityManagerInterface $entityManager, AuditLoggerService $auditLogger): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('face_enroll_'.$user->getId(), (string) $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['success' => false, 'message' => 'Jeton de securite invalide.'], Response::HTTP_FORBIDDEN);
        }

        $descriptor = $this->extractDescriptorPackage($request);

        if ($descriptor === null) {
            return $this->json(['success' => false, 'message' => 'Descriptor facial invalide.']);
        }

        $user->setFaceDescriptor($descriptor);
        $auditLogger->log($user, 'FACE_AUTH_ENROLLED', [
            'descriptor_size' => \count($descriptor['descriptor']),
            'model' => $descriptor['model'],
            'samples' => \count($descriptor['descriptors']),
        ]);
        $entityManager->flush();

        return $this->json([
            'success' => true,
            'message' => 'Connexion faciale activee pour ce compte.',
            'registeredAt' => $user->getFaceRegisteredAt()?->format(DATE_ATOM),
        ]);
    }

    #[Route('/api/face-auth/delete', name: 'app_face_auth_delete', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function delete(Request $request, EntityManagerInterface $entityManager, AuditLoggerService $auditLogger): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('face_delete_'.$user->getId(), (string) $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['success' => false, 'message' => 'Jeton de securite invalide.'], Response::HTTP_FORBIDDEN);
        }

        $user->setFaceDescriptor(null);
        $user->setFaceAuthEnabled(false);
        $user->setFaceRegisteredAt(null);
        $auditLogger->log($user, 'FACE_AUTH_DISABLED');
        $entityManager->flush();

        return $this->json(['success' => true, 'message' => 'Connexion faciale desactivee.']);
    }

    #[Route('/api/face-auth/login', name: 'app_face_auth_login', methods: ['POST'])]
    public function login(
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        AuditLoggerService $auditLogger,
        Security $security,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('face_login', (string) $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['success' => false, 'message' => 'Jeton de securite invalide.'], Response::HTTP_FORBIDDEN);
        }

        if (!$this->allowFacialAttempt($request)) {
            return $this->json(['success' => false, 'message' => 'Trop de tentatives. Reessayez dans quelques minutes.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $descriptor = $this->extractDescriptorPackage($request);

        if ($descriptor === null) {
            return $this->json(['success' => false, 'message' => 'Descriptor facial invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $email = mb_strtolower(trim((string) ($descriptor['email'] ?? '')));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->recordFacialAttempt($request);

            return $this->json([
                'success' => false,
                'message' => 'Saisissez votre email avant la verification faciale.',
            ], Response::HTTP_BAD_REQUEST);
        }

        if (!\in_array($descriptor['model'] ?? null, ['face-api', 'face-landmarks'], true)) {
            $this->recordFacialAttempt($request);

            return $this->json([
                'success' => false,
                'message' => 'Connexion faciale securisee indisponible. Reenregistrez votre visage depuis votre profil.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $candidate = $userRepository->findOneBy(['email' => $email]);

        if (!$candidate instanceof User || !$candidate->isFaceAuthEnabled()) {
            $this->recordFacialAttempt($request);

            return $this->json([
                'success' => false,
                'message' => 'Aucune connexion faciale activee pour cet email.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $storedDescriptor = $this->normalizeStoredDescriptorPackage($candidate->getFaceDescriptor());

        if ($storedDescriptor === null || $storedDescriptor['model'] !== $descriptor['model']) {
            $this->recordFacialAttempt($request);
            $auditLogger->log($candidate, 'FACE_LOGIN_FAILED', [
                'reason' => 'model_mismatch',
                'stored_model' => $storedDescriptor['model'] ?? null,
                'probe_model' => $descriptor['model'],
            ], true);

            return $this->json([
                'success' => false,
                'message' => 'Votre visage doit etre reenregistre depuis votre profil avant d utiliser Face ID.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $thresholds = $this->thresholdsForModel($descriptor['model']);
        $score = $this->matchScore($descriptor, $storedDescriptor);
        $match = $candidate;
        $bestDistance = $score['distance'];
        $bestSampleDistance = $score['sampleDistance'];

        if (
            !$match instanceof User
            || $bestDistance > $thresholds['distance']
            || $bestSampleDistance > $thresholds['sampleDistance']
        ) {
            $this->recordFacialAttempt($request);
            $auditLogger->log($match instanceof User ? $match : $candidate, 'FACE_LOGIN_FAILED', [
                'reason' => 'distance',
                'distance' => is_finite($bestDistance) ? round($bestDistance, 4) : null,
                'sample_distance' => is_finite($bestSampleDistance) ? round($bestSampleDistance, 4) : null,
                'threshold' => $thresholds['distance'],
                'sample_threshold' => $thresholds['sampleDistance'],
                'model' => $descriptor['model'],
            ], true);

            return $this->json([
                'success' => false,
                'message' => 'Visage non reconnu. Essayez encore ou connectez-vous avec votre email.',
                'distance' => is_finite($bestDistance) ? round($bestDistance, 4) : null,
                'sampleDistance' => is_finite($bestSampleDistance) ? round($bestSampleDistance, 4) : null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($match->isBlocked() || ($match->isPractitioner() && !$match->isVerified()) || ($match->isPharmacist() && !$match->isVerified())) {
            return $this->json(['success' => false, 'message' => 'Compte non autorise pour le moment.'], Response::HTTP_FORBIDDEN);
        }

        $match->resetFailedLoginAttempts();
        $match->setLastLoginAt(new \DateTime());
        $match->setLastLoginIp($request->getClientIp());
        $match->setLastUserAgent($request->headers->get('User-Agent'));
        $auditLogger->log($match, 'FACE_LOGIN_SUCCESS', [
            'distance' => round($bestDistance, 4),
            'sample_distance' => round($bestSampleDistance, 4),
            'threshold' => $thresholds['distance'],
            'model' => $descriptor['model'],
        ]);
        $entityManager->flush();

        $response = $security->login($match, null, 'main');

        return $this->json([
            'success' => true,
            'message' => 'Connexion faciale reussie.',
            'redirect' => $response?->headers->get('Location') ?: $this->generateUrl('app_dashboard'),
        ]);
    }

    private function extractDescriptorPackage(Request $request): ?array
    {
        $payload = json_decode($request->getContent(), true);

        if (!\is_array($payload)) {
            return null;
        }

        $model = \is_string($payload['model'] ?? null) ? $payload['model'] : 'pixel-grid';
        $descriptor = $this->normalizeDescriptor($payload['descriptor'] ?? null);
        $descriptors = $payload['descriptors'] ?? null;
        $email = \is_string($payload['email'] ?? null) ? mb_strtolower(trim($payload['email'])) : null;

        if ($descriptor === null || !\in_array($model, ['face-api', 'face-landmarks'], true)) {
            return null;
        }

        if (!\is_array($descriptors)) {
            $descriptors = [$descriptor];
        }

        $normalizedDescriptors = [];

        foreach ($descriptors as $sample) {
            $normalizedSample = $this->normalizeDescriptor($sample);

            if ($normalizedSample !== null && \count($normalizedSample) === \count($descriptor)) {
                $normalizedDescriptors[] = $normalizedSample;
            }
        }

        if ($normalizedDescriptors === []) {
            return null;
        }

        return [
            'model' => $model,
            'descriptor' => $descriptor,
            'descriptors' => \array_slice($normalizedDescriptors, 0, 8),
            'email' => $email,
        ];
    }

    private function normalizeStoredDescriptorPackage(?array $stored): ?array
    {
        if ($stored === null) {
            return null;
        }

        if (isset($stored['descriptor'])) {
            $descriptor = $this->normalizeDescriptor($stored['descriptor']);
            $descriptors = \is_array($stored['descriptors'] ?? null) ? $stored['descriptors'] : [$descriptor];
            $model = \is_string($stored['model'] ?? null) ? $stored['model'] : 'pixel-grid';
        } else {
            $descriptor = $this->normalizeDescriptor($stored);
            $descriptors = [$descriptor];
            $model = 'pixel-grid';
        }

        if ($descriptor === null || !\in_array($model, ['face-api', 'face-landmarks'], true)) {
            return null;
        }

        $normalizedDescriptors = [];

        foreach ($descriptors as $sample) {
            $normalizedSample = $this->normalizeDescriptor($sample);

            if ($normalizedSample !== null && \count($normalizedSample) === \count($descriptor)) {
                $normalizedDescriptors[] = $normalizedSample;
            }
        }

        if ($normalizedDescriptors === []) {
            return null;
        }

        return [
            'model' => $model,
            'descriptor' => $descriptor,
            'descriptors' => $normalizedDescriptors,
        ];
    }

    private function normalizeDescriptor(mixed $descriptor): ?array
    {
        if (!$this->isValidDescriptor($descriptor)) {
            return null;
        }

        return array_map(static fn ($value): float => round((float) $value, 6), array_values($descriptor));
    }

    private function isValidDescriptor(mixed $descriptor): bool
    {
        if (!\is_array($descriptor) || !\in_array(\count($descriptor), self::DESCRIPTOR_SIZES, true)) {
            return false;
        }

        foreach ($descriptor as $value) {
            if (!\is_numeric($value) || !is_finite((float) $value)) {
                return false;
            }
        }

        return true;
    }

    private function distance(array $left, array $right): float
    {
        $sum = 0.0;

        $size = min(\count($left), \count($right));

        for ($i = 0; $i < $size; ++$i) {
            $delta = (float) $left[$i] - (float) $right[$i];
            $sum += $delta * $delta;
        }

        return sqrt($sum);
    }

    private function matchScore(array $probePackage, array $storedPackage): array
    {
        if (\count($probePackage['descriptor']) !== \count($storedPackage['descriptor'])) {
            return ['distance' => INF, 'sampleDistance' => INF];
        }

        $averageDistance = $this->distance($probePackage['descriptor'], $storedPackage['descriptor']);
        $sampleDistances = [];

        foreach ($probePackage['descriptors'] as $probeSample) {
            $bestSampleDistance = INF;

            foreach ($storedPackage['descriptors'] as $storedSample) {
                if (\count($probeSample) !== \count($storedSample)) {
                    continue;
                }

                $bestSampleDistance = min($bestSampleDistance, $this->distance($probeSample, $storedSample));
            }

            if (is_finite($bestSampleDistance)) {
                $sampleDistances[] = $bestSampleDistance;
            }
        }

        if ($sampleDistances === []) {
            return ['distance' => INF, 'sampleDistance' => INF];
        }

        $sampleAverage = array_sum($sampleDistances) / \count($sampleDistances);

        return [
            'distance' => max($averageDistance, $sampleAverage),
            'sampleDistance' => max($sampleDistances),
        ];
    }

    private function thresholdsForModel(string $model): array
    {
        if ($model === 'face-api') {
            return [
                'distance' => self::MATCH_THRESHOLD_FACE_API,
                'sampleDistance' => self::MATCH_THRESHOLD_FACE_API_SAMPLE,
            ];
        }

        return [
            'distance' => self::MATCH_THRESHOLD_LANDMARKS,
            'sampleDistance' => self::MATCH_THRESHOLD_LANDMARKS_SAMPLE,
        ];
    }

    private function allowFacialAttempt(Request $request): bool
    {
        $session = $request->getSession();
        $attempts = array_filter(
            $session->get('face_login_attempts', []),
            static fn (int $timestamp): bool => $timestamp >= time() - self::ATTEMPT_WINDOW_SECONDS
        );
        $session->set('face_login_attempts', array_values($attempts));

        return \count($attempts) < self::ATTEMPT_LIMIT;
    }

    private function recordFacialAttempt(Request $request): void
    {
        $attempts = $request->getSession()->get('face_login_attempts', []);
        $attempts[] = time();
        $request->getSession()->set('face_login_attempts', $attempts);
    }
}
