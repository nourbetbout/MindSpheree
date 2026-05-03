<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\DocumentVerificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class DocumentAnalysisController extends AbstractController
{
    #[Route('/analyze-document', name: 'api_analyze_document', methods: ['POST'])]
    public function analyzeUploadedDocument(Request $request, DocumentVerificationService $verifier): JsonResponse
    {
        $file = $request->files->get('image') ?? $request->files->get('document');
        $result = $verifier->analyzeUploadedFile($file instanceof UploadedFile ? $file : null);

        return $this->json($result, $this->statusCodeFor($result));
    }

    #[Route('/admin/validations/{id}/analyze-document', name: 'app_validation_analyze_document', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function analyzeExistingDocument(
        User $user,
        Request $request,
        KernelInterface $kernel,
        DocumentVerificationService $verifier,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('analyze_document_'.$user->getId(), (string) $request->request->get('_token'))) {
            return $this->json([
                'document_type' => 'unknown',
                'is_valid' => false,
                'confidence' => 0.0,
                'missing_elements' => ['csrf_token'],
                'status' => 'REJECTED',
                'reason' => 'csrf_invalid',
            ], 403);
        }

        $path = $this->resolvePublicDocumentPath((string) $user->getVerificationDocuments(), $kernel->getProjectDir());
        if ($path === null) {
            return $this->json([
                'document_type' => 'unknown',
                'is_valid' => false,
                'confidence' => 0.0,
                'missing_elements' => ['document'],
                'status' => 'REJECTED',
                'reason' => 'document_missing',
            ], 400);
        }

        $result = $verifier->analyzePath($path);

        return $this->json($result, $this->statusCodeFor($result));
    }

    private function resolvePublicDocumentPath(string $documentUrl, string $projectDir): ?string
    {
        $documentUrl = trim($documentUrl);
        if ($documentUrl === '') {
            return null;
        }

        $path = parse_url($documentUrl, PHP_URL_PATH);
        if (!\is_string($path) || $path === '') {
            return null;
        }

        $relativePath = ltrim(str_replace('\\', '/', $path), '/');
        $fullPath = $projectDir.'/public/'.$relativePath;
        $realPublicDir = realpath($projectDir.'/public');
        $realFile = realpath($fullPath);

        if ($realPublicDir === false || $realFile === false || !str_starts_with($realFile, $realPublicDir)) {
            return null;
        }

        return $realFile;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function statusCodeFor(array $result): int
    {
        return match ($result['reason'] ?? null) {
            'invalid_image', 'empty_text', 'document_missing' => 400,
            'ocr_failure' => 502,
            default => 200,
        };
    }
}
