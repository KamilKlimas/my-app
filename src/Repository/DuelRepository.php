<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Duel;
use App\Model\DuelRadar;
use App\Model\SkippedDuel;

interface DuelRepository
{
    /** @return list<Duel> the tracked player's lost duels, by round and tick */
    public function findForDemo(int $userId, int $demoId): array;

    public function findOwned(int $userId, int $duelId): ?Duel;

    /** The same duels as findOwned(), as radar points with levels and the other deaths of the round; null = not the user's tracked duel */
    public function findRadar(int $userId, int $duelId): ?DuelRadar;

    /** @return list<SkippedDuel> every player's skipped duels of a ready demo the user owns, by round and tick */
    public function skippedForDemo(int $userId, int $demoId): array;

    /** @return array<int, int> demo id => the tracked player's lost duels, only demos with at least one */
    public function lostCountsForUser(int $userId): array;

    /** @return list<array{code: ?string, lost: int, trainable: int}> one row per primary diagnosis code, most frequent first */
    public function primaryCountsForUser(int $userId): array;
}
