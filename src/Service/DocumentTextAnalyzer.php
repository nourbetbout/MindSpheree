<?php

namespace App\Service;

class DocumentTextAnalyzer
{
    /**
     * @return array{
     *     document_type: string,
     *     is_valid: bool,
     *     confidence: float,
     *     missing_elements: list<string>,
     *     status: string,
     *     reason: string,
     *     detected: array{document_type: bool, date: bool, name: bool, signature_or_cachet: bool}
     * }
     */
    public function analyze(string $text): array
    {
        $normalized = $this->normalize($text);
        $documentType = $this->detectDocumentType($normalized);
        $hasDocumentType = $documentType !== 'unknown';
        $hasDate = $this->containsDate($normalized);
        $hasName = $this->containsName($normalized);
        $hasSignatureOrCachet = $this->containsAny($normalized, ['signature', 'cachet', 'tampon', 'sceau']);

        $confidence = 0.0;
        $confidence += $hasDocumentType ? 0.3 : 0.0;
        $confidence += $hasDate ? 0.3 : 0.0;
        $confidence += $hasName ? 0.2 : 0.0;
        $confidence += $hasSignatureOrCachet ? 0.2 : 0.0;
        $confidence = round(min(1.0, $confidence), 2);

        $missingElements = [];
        if (!$hasDocumentType) {
            $missingElements[] = 'document_type';
        }
        if (!$hasDate) {
            $missingElements[] = 'date';
        }
        if (!$hasName) {
            $missingElements[] = 'name';
        }
        if (!$hasSignatureOrCachet) {
            $missingElements[] = 'signature_or_cachet';
        }

        $isValid = $hasDocumentType && $hasDate && $hasName;
        $status = $this->statusFromConfidence($confidence);

        return [
            'document_type' => $documentType,
            'is_valid' => $isValid,
            'confidence' => $confidence,
            'missing_elements' => $missingElements,
            'status' => $status,
            'reason' => $this->buildReason($isValid, $status, $missingElements),
            'detected' => [
                'document_type' => $hasDocumentType,
                'date' => $hasDate,
                'name' => $hasName,
                'signature_or_cachet' => $hasSignatureOrCachet,
            ],
        ];
    }

    private function detectDocumentType(string $text): string
    {
        if ($this->containsAny($text, ['certificat medical', 'certificat medicale'])) {
            return 'certificat_medical';
        }

        if ($this->containsAny($text, ['attestation'])) {
            return 'attestation';
        }

        if ($this->containsAny($text, ['certificat'])) {
            return 'certificat';
        }

        return 'unknown';
    }

    private function containsDate(string $text): bool
    {
        $patterns = [
            '/\b\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}\b/u',
            '/\b\d{4}[\/\-.]\d{1,2}[\/\-.]\d{1,2}\b/u',
            '/\b\d{1,2}\s+(janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre|january|february|march|april|may|june|july|august|september|october|november|december)\s+\d{2,4}\b/u',
            '/\b(date|fait le|delivre le|etabli le)\b/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    private function containsName(string $text): bool
    {
        $patterns = [
            '/\b(nom|name|patient|docteur|dr|monsieur|madame|mme|mr|m)\b/u',
            '/\b(nom|name)\s*[:\-]\s*[a-z][a-z\s\-]{2,}/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $needles
     */
    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, [
            'à' => 'a',
            'â' => 'a',
            'ä' => 'a',
            'ç' => 'c',
            'é' => 'e',
            'è' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'î' => 'i',
            'ï' => 'i',
            'ô' => 'o',
            'ö' => 'o',
            'ù' => 'u',
            'û' => 'u',
            'ü' => 'u',
        ]);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    private function statusFromConfidence(float $confidence): string
    {
        if ($confidence >= 0.8) {
            return 'ACCEPTED';
        }

        if ($confidence >= 0.5) {
            return 'REVIEW';
        }

        return 'REJECTED';
    }

    /**
     * @param list<string> $missingElements
     */
    private function buildReason(bool $isValid, string $status, array $missingElements): string
    {
        if ($isValid && $status === 'ACCEPTED') {
            return 'Document accepte: type, date, nom et signature/cachet detectes.';
        }

        if ($isValid) {
            return 'Document probablement valide, mais une verification humaine est recommandee.';
        }

        return 'Document incomplet: '.implode(', ', $missingElements).'.';
    }
}
