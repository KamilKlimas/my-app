<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Duel;

interface DuelRepository
{
    /** @return list<Duel> the tracked player's lost duels, by round and tick */
    public function findForDemo(int $userId, int $demoId): array;

    public function findOwned(int $userId, int $duelId): ?Duel;

    /** @return list<array{code: ?string, lost: int, trainable: int}> one row per primary diagnosis code, most frequent first */
    public function primaryCountsForUser(int $userId): array;
}
