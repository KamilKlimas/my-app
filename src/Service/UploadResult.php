<?php

declare(strict_types=1);

namespace App\Service;

final readonly class UploadResult
{
    private function __construct(
        public ?int $demoId,
        public ?string $errorCode,
    ) {
    }

    public static function queued(int $demoId): self
    {
        return new self($demoId, null);
    }

    public static function rejected(string $errorCode): self
    {
        return new self(null, $errorCode);
    }
}
