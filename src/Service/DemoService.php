<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Demo;
use App\Repository\DemoRepository;

final class DemoService
{
    public function __construct(private readonly DemoRepository $demos)
    {
    }

    /** @return list<Demo> */
    public function listFor(int $userId, ?string $mapName): array
    {
        return $this->demos->findForUser($userId, $mapName);
    }

    public function totalFor(int $userId): int
    {
        return $this->demos->countForUser($userId);
    }

    /** @return list<string> */
    public function mapNamesFor(int $userId): array
    {
        return $this->demos->mapNamesForUser($userId);
    }

    public function findFor(int $userId, int $demoId): ?Demo
    {
        return $this->demos->findOwned($userId, $demoId);
    }
}
