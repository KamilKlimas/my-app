<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Demo
{
    public function __construct(
        public int $id,
        public int $userId,
        public ?string $mapName,
        public string $filePath,
        public DemoStatus $status,
        public int $progress,
        public ?string $errorCode,
        public ?\DateTimeImmutable $playedAt,
        public \DateTimeImmutable $uploadedAt,
        public ?\DateTimeImmutable $processedAt,
        public ?SteamId $trackedSteamId,
        public ?int $roundsPlayed,
        public ?int $durationSeconds,
    ) {
    }
}
