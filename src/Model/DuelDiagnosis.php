<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DuelDiagnosis
{
    public function __construct(
        public DiagnosisCode $code,
        public ?float $measuredValue,
        public ?float $threshold,
        public ?string $unit,
        public int $severity,
        public bool $trainable,
    ) {
    }
}
