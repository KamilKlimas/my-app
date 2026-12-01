<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Demo;

interface DemoRepository
{
    /** @return list<Demo> newest upload first */
    public function findForUser(int $userId, ?string $mapName): array;

    public function findOwned(int $userId, int $demoId): ?Demo;

    public function countForUser(int $userId): int;

    /** @return list<string> */
    public function mapNamesForUser(int $userId): array;
}
