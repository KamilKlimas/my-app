<?php

declare(strict_types=1);

namespace App\Repository;

interface PatternRepository
{
    public const int WINDOW_DAYS = 30;

    /**
     * @return array<int, int> duel id => tracked lost duels with the same map, cell, level and primary diagnosis,
     *                         uploaded in the WINDOW_DAYS up to this demo, the duel itself included; no key = no diagnosis
     */
    public function repeatsForDemo(int $userId, int $demoId): array;
}
