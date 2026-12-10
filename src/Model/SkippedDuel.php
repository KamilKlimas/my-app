<?php

declare(strict_types=1);

namespace App\Model;

final readonly class SkippedDuel
{
    public function __construct(
        public int $roundNumber,
        public int $deathTick,
        public SkipReason $reason,
        public int $missingTick,
        public bool $tracked,
    ) {
    }
}
