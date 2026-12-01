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

    /** Demos still waiting for the worker (pending or processing). */
    public function countActiveForUser(int $userId): int;

    /** @return int the id of the new pending demo */
    public function create(int $userId, string $filePath): int;

    /** @return list<string> */
    public function mapNamesForUser(int $userId): array;
}
