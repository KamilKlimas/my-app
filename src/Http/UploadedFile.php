<?php

declare(strict_types=1);

namespace App\Http;

final readonly class UploadedFile
{
    public function __construct(
        public string $clientName,
        public int $size,
        public string $temporaryPath,
        public int $error,
    ) {
    }

    /** @param array<string, mixed> $files the $_FILES array */
    public static function fromFiles(array $files, string $field): self
    {
        $entry = $files[$field] ?? ['name' => '', 'size' => 0, 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE];

        if (!is_array($entry)
            || !is_string($entry['name'] ?? null)
            || !is_string($entry['tmp_name'] ?? null)
            || !is_int($entry['size'] ?? null)
            || !is_int($entry['error'] ?? null)
        ) {
            throw new BadRequest('Upload field must be a single file: ' . $field);
        }

        return new self($entry['name'], $entry['size'], $entry['tmp_name'], $entry['error']);
    }
}
