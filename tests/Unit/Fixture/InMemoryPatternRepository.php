<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Repository\PatternRepository;

final class InMemoryPatternRepository implements PatternRepository
{
    /** @var array<string, array<int, int>> */
    private array $repeats = [];

    /** @param array<int, int> $repeats */
    public function setRepeats(int $userId, int $demoId, array $repeats): void
    {
        $this->repeats[$userId . ':' . $demoId] = $repeats;
    }

    public function repeatsForDemo(int $userId, int $demoId): array
    {
        return $this->repeats[$userId . ':' . $demoId] ?? [];
    }
}
