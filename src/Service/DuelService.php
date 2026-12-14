<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\DemoPlayer;
use App\Model\Duel;
use App\Model\DuelStats;
use App\Model\SkippedDuel;
use App\Model\SteamId;
use App\Model\Tracking;
use App\Repository\DemoRepository;
use App\Repository\DuelRepository;
use App\Repository\PatternRepository;

final class DuelService
{
    public const int MIN_REPEATS = 2;

    public function __construct(
        private readonly DuelRepository $duels,
        private readonly DemoRepository $demos,
        private readonly PatternRepository $patterns,
    ) {
    }

    /** @return list<Duel> */
    public function duelsFor(int $userId, int $demoId): array
    {
        return $this->duels->findForDemo($userId, $demoId);
    }

    /** @return list<SkippedDuel> */
    public function skippedFor(int $userId, int $demoId): array
    {
        return $this->duels->skippedForDemo($userId, $demoId);
    }

    /** @return array<int, int> duel id => repeats, only duels that repeat at least MIN_REPEATS times */
    public function repeatsFor(int $userId, int $demoId): array
    {
        return array_filter(
            $this->patterns->repeatsForDemo($userId, $demoId),
            static fn (int $repeats): bool => $repeats >= self::MIN_REPEATS,
        );
    }

    public function trackedPlayerFor(int $userId, int $demoId): ?DemoPlayer
    {
        return $this->demos->trackedPlayerFor($userId, $demoId);
    }

    public function trackingFor(int $userId, int $demoId): ?Tracking
    {
        return $this->demos->trackingFor($userId, $demoId);
    }

    /**
     * Without an id the first trainable duel, else the first one; an id that is not in the list gives null.
     *
     * @param list<Duel> $duels
     */
    public function selectDuel(array $duels, ?int $duelId): ?Duel
    {
        foreach ($duels as $duel) {
            if ($duelId === null ? $duel->trainable : $duel->id === $duelId) {
                return $duel;
            }
        }

        return $duelId === null ? ($duels[0] ?? null) : null;
    }

    public function findDuel(int $userId, int $duelId): ?Duel
    {
        return $this->duels->findOwned($userId, $duelId);
    }

    /** @return list<DemoPlayer> */
    public function playersFor(int $userId, int $demoId): array
    {
        return $this->demos->playersFor($userId, $demoId);
    }

    public function choosePlayer(int $userId, int $demoId, SteamId $steamId): bool
    {
        return $this->demos->setTrackedPlayer($userId, $demoId, $steamId);
    }

    /** @return array<int, int> demo id => lost duels of the tracked player; a demo without any is absent */
    public function lostCountsFor(int $userId): array
    {
        return $this->duels->lostCountsForUser($userId);
    }

    public function statsFor(int $userId): DuelStats
    {
        $lost = 0;
        $trainable = 0;
        $primaryCounts = [];

        foreach ($this->duels->primaryCountsForUser($userId) as $row) {
            $lost += $row['lost'];
            $trainable += $row['trainable'];

            if ($row['code'] !== null) {
                $primaryCounts[$row['code']] = $row['lost'];
            }
        }

        return new DuelStats($this->demos->countReadyForUser($userId), $lost, $trainable, $primaryCounts);
    }
}
