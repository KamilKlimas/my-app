<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DuelStats
{
    /**
     * @param int $trackedDemos ready demos with the tracked player in them; only they can have lost duels
     * @param array<string, int> $primaryCounts lost duels per primary diagnosis code
     */
    public function __construct(
        public int $demosAnalysed,
        public int $trackedDemos,
        public int $lostDuels,
        public int $trainableDuels,
        public array $primaryCounts,
    ) {
    }

    public function duelsPerMatch(): float
    {
        return $this->trackedDemos === 0 ? 0.0 : round($this->lostDuels / $this->trackedDemos, 1);
    }

    public function trainablePercent(): int
    {
        return $this->lostDuels === 0 ? 0 : (int) round($this->trainableDuels / $this->lostDuels * 100);
    }

    /** @return ?array{code: DiagnosisCode, share: int} share in percent of all lost duels */
    public function topIssue(): ?array
    {
        if ($this->primaryCounts === []) {
            return null;
        }

        $counts = $this->primaryCounts;
        arsort($counts);
        $code = (string) array_key_first($counts);

        return ['code' => DiagnosisCode::from($code), 'share' => (int) round($counts[$code] / $this->lostDuels * 100)];
    }
}
