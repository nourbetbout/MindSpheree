<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PrescriptionAiReader
{
    private const HF_API_URL = 'https://router.huggingface.co/v1/chat/completions';
    private const OPENROUTER_API_URL = 'https://openrouter.ai/api/v1/chat/completions';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $hfApiToken = null,
        private readonly string $hfModel = 'Qwen/Qwen2.5-7B-Instruct',
        private readonly ?string $openRouterApiKey = null,
        private readonly string $openRouterModel = 'openrouter/free',
    ) {
    }

    /**
     * @return array{summary: string, medications: array<int, array{name: string, dosage: string, frequency: string, duration: string, confidence: int}>}
     */
    public function analyze(string $content): array
    {
        $content = trim($content);
        if ($content === '') {
            return ['summary' => 'Ordonnance vide.', 'medications' => []];
        }

        $prompt = $this->buildPrompt($content);
        $openRouterApiKey = trim((string) $this->openRouterApiKey);
        $hfApiToken = trim((string) $this->hfApiToken);

        try {
            if ($openRouterApiKey !== '') {
                return $this->requestAi(self::OPENROUTER_API_URL, $this->openRouterModel, $openRouterApiKey, $prompt);
            }

            if ($hfApiToken !== '') {
                return $this->requestAi(self::HF_API_URL, $this->hfModel, $hfApiToken, $prompt);
            }
        } catch (ExceptionInterface|\RuntimeException) {
            return $this->fallbackExtract($content);
        }

        return $this->fallbackExtract($content);
    }

    /**
     * @return array{summary: string, medications: array<int, array{name: string, dosage: string, frequency: string, duration: string, confidence: int}>}
     */
    private function requestAi(string $url, string $model, string $token, string $prompt): array
    {
        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'model' => $model,
                'temperature' => 0.1,
                'max_tokens' => 900,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Tu lis une ordonnance medicale. Retourne uniquement un JSON strict. Ne remplace pas le pharmacien et ne donne pas de conseil medical.',
                    ],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ],
            'timeout' => 45,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('AI pharmacy reader HTTP '.$response->getStatusCode());
        }

        $payload = $response->toArray(false);
        $content = (string) ($payload['choices'][0]['message']['content'] ?? '');
        $decoded = $this->decodeJson($content);
        $medications = [];

        foreach (($decoded['medications'] ?? []) as $item) {
            if (!is_array($item) || trim((string) ($item['name'] ?? '')) === '') {
                continue;
            }

            $medications[] = [
                'name' => trim((string) $item['name']),
                'dosage' => trim((string) ($item['dosage'] ?? '')),
                'frequency' => trim((string) ($item['frequency'] ?? '')),
                'duration' => trim((string) ($item['duration'] ?? '')),
                'confidence' => max(0, min(100, (int) ($item['confidence'] ?? 80))),
            ];
        }

        if ($medications === []) {
            return $this->fallbackExtract($content);
        }

        return [
            'summary' => trim((string) ($decoded['summary'] ?? 'Medicaments detectes par lecture IA.')),
            'medications' => $medications,
        ];
    }

    private function buildPrompt(string $content): string
    {
        return implode("\n", [
            'Lis cette ordonnance et extrais uniquement les medicaments.',
            'Ignore les salutations, diagnostics, notes administratives et conseils.',
            'Pour chaque medicament, detecte le nom, dosage, frequence, duree si presents.',
            'Format JSON attendu:',
            '{"summary":"lecture courte","medications":[{"name":"...","dosage":"...","frequency":"...","duration":"...","confidence":90}]}',
            'Ordonnance:',
            $content,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $content): array
    {
        $trimmed = trim($content);
        $trimmed = preg_replace('/^```json\s*|\s*```$/', '', $trimmed) ?? $trimmed;
        $decoded = json_decode($trimmed, true);

        if (!is_array($decoded) && preg_match('/\{.*\}/s', $trimmed, $matches)) {
            $decoded = json_decode($matches[0], true);
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid AI JSON.');
        }

        return $decoded;
    }

    /**
     * @return array{summary: string, medications: array<int, array{name: string, dosage: string, frequency: string, duration: string, confidence: int}>}
     */
    private function fallbackExtract(string $content): array
    {
        $medications = [];
        $lines = preg_split('/\R+/', $content) ?: [];

        foreach ($lines as $line) {
            $line = trim((string) preg_replace('/^[\-\*\d\.\)\s]+/', '', $line));
            if ($line === '' || mb_strlen($line) < 3) {
                continue;
            }

            if (preg_match('/^(?<name>[A-Za-zÀ-ÿ][A-Za-zÀ-ÿ0-9\s\-]+?)(?:\s+(?<dosage>\d+\s?(?:mg|g|ml|ui|mcg|%)))?(?:\s*[-:]\s*(?<rest>.*))?$/iu', $line, $matches)) {
                $name = trim($matches['name']);
                if (mb_strlen($name) > 80) {
                    continue;
                }

                $medications[] = [
                    'name' => $name,
                    'dosage' => trim((string) ($matches['dosage'] ?? '')),
                    'frequency' => trim((string) ($matches['rest'] ?? '')),
                    'duration' => '',
                    'confidence' => 55,
                ];
            }
        }

        return [
            'summary' => $medications === [] ? 'Aucun medicament detecte automatiquement.' : 'Medicaments detectes par extraction locale apres indisponibilite IA.',
            'medications' => array_values(array_slice($medications, 0, 12)),
        ];
    }
}
