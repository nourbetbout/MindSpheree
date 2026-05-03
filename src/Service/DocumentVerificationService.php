<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class DocumentVerificationService
{
    public function __construct(
        private readonly DocumentUploadValidator $uploadValidator,
        private readonly OcrService $ocrService,
        private readonly DocumentTextAnalyzer $textAnalyzer,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function analyzeUploadedFile(?UploadedFile $file): array
    {
        $errors = $this->uploadValidator->validate($file);
        if ($errors !== []) {
            return $this->errorResult('REJECTED', 'invalid_image', $errors);
        }

        return $this->analyzePath($file->getPathname());
    }

    /**
     * @return array<string, mixed>
     */
    public function analyzePath(string $path): array
    {
        $errors = $this->uploadValidator->validateLocalImage($path);
        if ($errors !== []) {
            return $this->errorResult('REJECTED', 'invalid_image', $errors);
        }

        try {
            $ocrResult = $this->ocrService->extractText($path);
        } catch (\RuntimeException $exception) {
            return $this->errorResult('REVIEW', 'ocr_failure', [$exception->getMessage()]);
        }

        $text = trim((string) $ocrResult['text']);
        if ($text === '') {
            return $this->errorResult('REJECTED', 'empty_text', ['Aucun texte detecte dans le document.'], [
                'ocr_engine' => $ocrResult['engine'],
            ]);
        }

        return array_merge($this->textAnalyzer->analyze($text), [
            'ocr_engine' => $ocrResult['engine'],
            'extracted_text' => $text,
        ]);
    }

    /**
     * @param list<string> $missingElements
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function errorResult(string $status, string $type, array $missingElements, array $extra = []): array
    {
        return array_merge([
            'document_type' => 'unknown',
            'is_valid' => false,
            'confidence' => 0.0,
            'missing_elements' => $missingElements,
            'status' => $status,
            'reason' => $type,
        ], $extra);
    }
}
