<?php

namespace App\Service;

use App\Entity\RapportsIa;

class CrisisDetectionService
{
    /**
     * @param array<string, mixed>|null $theme
     * @param array<string, mixed> $responses
     *
     * @return array{
     *     detected: bool,
     *     immediate: bool,
     *     risk_level: string,
     *     status: string,
     *     triggered: list<array{key: string, question: string, answer: int|null}>,
     *     safety_summary: string|null,
     *     strongest_message: bool
     * }
     */
    public function assess(?array $theme, array $responses): array
    {
        $triggered = [];
        $immediate = false;

        foreach (($theme['questions'] ?? []) as $question) {
            if (!is_array($question)) {
                continue;
            }

            $key = (string) ($question['key'] ?? '');
            $label = (string) ($question['label'] ?? '');
            $value = $responses[$key] ?? null;

            if (!$this->isCrisisQuestion((string) ($theme['key'] ?? ''), $label)) {
                continue;
            }

            $numeric = is_numeric($value) ? max(0, min(3, (int) $value)) : null;
            if ($numeric !== null && $numeric >= 2) {
                $triggered[] = [
                    'key' => $key,
                    'question' => $label,
                    'answer' => $numeric,
                ];
            }

            if ($numeric === 3) {
                $immediate = true;
            }
        }

        $detected = $triggered !== [];

        return [
            'detected' => $detected,
            'immediate' => $immediate,
            'risk_level' => $detected ? RapportsIa::RISK_CRITICAL : RapportsIa::RISK_LOW,
            'status' => $detected ? RapportsIa::STATUS_URGENT_REVIEW : RapportsIa::STATUS_COMPLETED,
            'triggered' => $triggered,
            'safety_summary' => $detected
                ? 'Vos réponses peuvent indiquer une détresse importante. Une aide professionnelle rapide est recommandée, sans établir de diagnostic.'
                : null,
            'strongest_message' => $immediate,
        ];
    }

    private function isCrisisQuestion(string $themeKey, string $label): bool
    {
        if ($themeKey === 'urgent_situation') {
            return true;
        }

        $normalized = $this->normalize($label);
        foreach (['faire du mal', 'vie ne valait', 'ne plus pouvoir faire face', 'aide immediate', 'danger'] as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace(['é', 'è', 'ê', 'à', 'ù', 'î', 'ï', 'ô'], ['e', 'e', 'e', 'a', 'u', 'i', 'i', 'o'], $value);

        return preg_replace('/\s+/', ' ', $value) ?? $value;
    }
}
