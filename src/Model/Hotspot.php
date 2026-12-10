<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Hotspot
{
    public function __construct(
        public int $cellX,
        public int $cellY,
        public int $level,
        public int $deaths,
        public int $trainableDeaths,
        public ?DiagnosisCode $mainIssue,
        public int $mainIssueDeaths,
    ) {
    }
}
