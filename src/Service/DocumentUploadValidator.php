<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class DocumentUploadValidator
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
    ];

    private const MAX_SIZE_BYTES = 5 * 1024 * 1024;

    /**
     * @return list<string>
     */
    public function validate(?UploadedFile $file): array
    {
        $errors = [];

        if (!$file instanceof UploadedFile) {
            return ['Aucun fichier image fourni.'];
        }

        if (!$file->isValid()) {
            $errors[] = 'Le fichier envoye est invalide.';
        }

        if ($file->getSize() !== null && $file->getSize() > self::MAX_SIZE_BYTES) {
            $errors[] = 'Le fichier depasse la taille maximale de 5 Mo.';
        }

        if (!\in_array((string) $file->getMimeType(), self::ALLOWED_MIME_TYPES, true)) {
            $errors[] = 'Seuls les fichiers JPG et PNG sont acceptes.';
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function validateLocalImage(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['Le document est introuvable ou illisible.'];
        }

        $size = filesize($path);
        if ($size !== false && $size > self::MAX_SIZE_BYTES) {
            return ['Le fichier depasse la taille maximale de 5 Mo.'];
        }

        $mimeType = mime_content_type($path);
        if (!\in_array((string) $mimeType, self::ALLOWED_MIME_TYPES, true)) {
            return ['Seuls les fichiers JPG et PNG sont acceptes.'];
        }

        return [];
    }
}
