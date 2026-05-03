<?php

namespace App\Service;

use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class OcrService
{
    private const OCR_SPACE_URL = 'https://api.ocr.space/parse/image';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @return array{text: string, engine: string}
     */
    public function extractText(string $path): array
    {
        $engine = strtolower(trim((string) ($_ENV['DOCUMENT_OCR_ENGINE'] ?? $_SERVER['DOCUMENT_OCR_ENGINE'] ?? 'auto')));
        $apiKey = trim((string) ($_ENV['OCR_SPACE_API_KEY'] ?? $_SERVER['OCR_SPACE_API_KEY'] ?? ''));

        if ($engine === 'ocrspace' || ($engine === 'auto' && $apiKey !== '')) {
            try {
                return [
                    'text' => $this->extractWithOcrSpace($path, $apiKey),
                    'engine' => 'ocr.space',
                ];
            } catch (\RuntimeException|ExceptionInterface) {
                if ($engine === 'ocrspace') {
                    throw new \RuntimeException('OCR.space n a pas pu lire le document.');
                }
            }
        }

        if ($engine === 'ocrspace') {
            throw new \RuntimeException('OCR_SPACE_API_KEY est requis pour OCR.space.');
        }

        return [
            'text' => $this->extractWithTesseract($path),
            'engine' => 'tesseract',
        ];
    }

    /**
     * @throws ExceptionInterface
     */
    private function extractWithOcrSpace(string $path, string $apiKey): string
    {
        if ($apiKey === '') {
            throw new \RuntimeException('OCR_SPACE_API_KEY est manquant.');
        }

        $response = $this->httpClient->request('POST', self::OCR_SPACE_URL, [
            'headers' => [
                'apikey' => $apiKey,
            ],
            'body' => [
                'language' => 'fre',
                'isOverlayRequired' => 'false',
                'scale' => 'true',
                'OCREngine' => '2',
                'file' => fopen($path, 'r'),
            ],
            'timeout' => 45,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('OCR.space HTTP '.$response->getStatusCode());
        }

        $payload = $response->toArray(false);
        if (($payload['IsErroredOnProcessing'] ?? false) === true) {
            $message = $payload['ErrorMessage'] ?? $payload['ErrorDetails'] ?? 'Erreur OCR.space.';
            throw new \RuntimeException(\is_array($message) ? implode(' ', $message) : (string) $message);
        }

        $texts = [];
        foreach (($payload['ParsedResults'] ?? []) as $result) {
            $parsedText = trim((string) ($result['ParsedText'] ?? ''));
            if ($parsedText !== '') {
                $texts[] = $parsedText;
            }
        }

        return trim(implode("\n", $texts));
    }

    private function extractWithTesseract(string $path): string
    {
        $process = new Process(['tesseract', $path, 'stdout', '-l', 'fra+eng']);
        $process->setTimeout(45);
        $process->run();

        if (!$process->isSuccessful()) {
            $fallback = new Process(['tesseract', $path, 'stdout']);
            $fallback->setTimeout(45);
            $fallback->run();

            if (!$fallback->isSuccessful()) {
                throw new \RuntimeException('Tesseract OCR est indisponible ou n a pas pu lire le document.');
            }

            return trim($fallback->getOutput());
        }

        return trim($process->getOutput());
    }
}
