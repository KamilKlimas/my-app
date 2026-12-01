<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\UploadedFile;
use App\Repository\DemoRepository;

final class DemoUploadService
{
    public const int MAX_BYTES = 300 * 1024 * 1024;
    public const int MAX_ACTIVE_DEMOS = 3;
    private const string HEADER = "PBDEMS2\0";
    private const array ALLOWED_MIME_TYPES = ['application/octet-stream'];

    public function __construct(
        private readonly DemoRepository $demos,
        private readonly DemoStorage $storage,
    ) {
    }

    /** @return ?string error code (upload.error.<code>); null when the demo was stored and queued */
    public function upload(int $userId, UploadedFile $file): ?string
    {
        $error = $this->checkTransfer($file) ?? $this->checkContent($file);

        if ($error !== null) {
            return $error;
        }

        if ($this->demos->countActiveForUser($userId) >= self::MAX_ACTIVE_DEMOS) {
            return 'too_many_active';
        }

        $this->save($userId, $file->temporaryPath);

        return null;
    }

    private function checkTransfer(UploadedFile $file): ?string
    {
        return match ($file->error) {
            UPLOAD_ERR_OK => $this->checkSize($file->size),
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'file_too_large',
            UPLOAD_ERR_NO_FILE => 'no_file',
            default => 'upload_failed',
        };
    }

    private function checkSize(int $size): ?string
    {
        return match (true) {
            $size <= 0 => 'file_empty',
            $size > self::MAX_BYTES => 'file_too_large',
            default => null,
        };
    }

    private function checkContent(UploadedFile $file): ?string
    {
        if (strtolower(pathinfo($file->clientName, PATHINFO_EXTENSION)) !== 'dem') {
            return 'bad_extension';
        }

        // The demo format has no libmagic signature, so finfo only turns away obvious other types.
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file->temporaryPath);

        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            return 'bad_type';
        }

        return $this->startsWithHeader($file->temporaryPath) ? null : 'invalid_header';
    }

    private function startsWithHeader(string $path): bool
    {
        return file_get_contents($path, false, null, 0, strlen(self::HEADER)) === self::HEADER;
    }

    // File first, row second: a worker must never find a row whose file is missing.
    private function save(int $userId, string $temporaryPath): void
    {
        $relativePath = $this->storage->store($temporaryPath);

        try {
            $this->demos->create($userId, $relativePath);
        } catch (\Throwable $failure) {
            $this->storage->delete($relativePath);

            throw $failure;
        }
    }
}
