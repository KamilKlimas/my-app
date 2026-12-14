<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Model\Duel;
use App\Model\DuelRadar;
use App\Model\SkippedDuel;
use App\Repository\DuelRepository;

final class InMemoryDuelRepository implements DuelRepository
{
    /** @var list<array{userId: int, duel: Duel}> */
    private array $duels = [];

    /** @var list<array{userId: int, radar: DuelRadar}> */
    private array $radars = [];

    /** @var array<int, list<array{code: ?string, lost: int, trainable: int}>> */
    private array $primaryCounts = [];

    /** @var list<array{userId: int, demoId: int, duel: SkippedDuel}> */
    private array $skipped = [];

    public function add(int $userId, Duel $duel): void
    {
        $this->duels[] = ['userId' => $userId, 'duel' => $duel];
    }

    public function addRadar(int $userId, DuelRadar $radar): void
    {
        $this->radars[] = ['userId' => $userId, 'radar' => $radar];
    }

    public function addSkipped(int $userId, int $demoId, SkippedDuel $duel): void
    {
        $this->skipped[] = ['userId' => $userId, 'demoId' => $demoId, 'duel' => $duel];
    }

    /** @param list<array{code: ?string, lost: int, trainable: int}> $rows */
    public function setPrimaryCounts(int $userId, array $rows): void
    {
        $this->primaryCounts[$userId] = $rows;
    }

    public function findForDemo(int $userId, int $demoId): array
    {
        $own = array_filter(
            $this->duels,
            static fn (array $entry): bool => $entry['userId'] === $userId && $entry['duel']->demoId === $demoId,
        );

        return array_values(array_map(static fn (array $entry): Duel => $entry['duel'], $own));
    }

    public function findOwned(int $userId, int $duelId): ?Duel
    {
        foreach ($this->duels as $entry) {
            if ($entry['userId'] === $userId && $entry['duel']->id === $duelId) {
                return $entry['duel'];
            }
        }

        return null;
    }

    public function findRadar(int $userId, int $duelId): ?DuelRadar
    {
        foreach ($this->radars as $entry) {
            if ($entry['userId'] === $userId && $entry['radar']->duelId === $duelId) {
                return $entry['radar'];
            }
        }

        return null;
    }

    public function skippedForDemo(int $userId, int $demoId): array
    {
        $own = array_filter(
            $this->skipped,
            static fn (array $entry): bool => $entry['userId'] === $userId && $entry['demoId'] === $demoId,
        );

        return array_values(array_map(static fn (array $entry): SkippedDuel => $entry['duel'], $own));
    }

    public function lostCountsForUser(int $userId): array
    {
        $counts = [];

        foreach ($this->duels as $entry) {
            if ($entry['userId'] === $userId) {
                $counts[$entry['duel']->demoId] = ($counts[$entry['duel']->demoId] ?? 0) + 1;
            }
        }

        return $counts;
    }

    public function primaryCountsForUser(int $userId): array
    {
        return $this->primaryCounts[$userId] ?? [];
    }
}
