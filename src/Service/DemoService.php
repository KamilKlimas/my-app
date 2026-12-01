<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Demo;
use App\Model\DemoStatus;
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

    /** @return ?array<string, int|string> null when the demo is missing or not the user's */
    public function statusFor(int $userId, int $demoId): ?array
    {
        $demo = $this->demos->findOwned($userId, $demoId);

        if ($demo === null) {
            return null;
        }

        $status = ['status' => $demo->status->value, 'progress' => $demo->progress];

        if ($demo->status === DemoStatus::Failed && $demo->errorCode !== null) {
            $status['errorCode'] = $demo->errorCode;
        }

        if ($demo->status === DemoStatus::Ready && $demo->mapName !== null) {
            $status['map'] = $demo->mapName;
        }

        return $status;
    }
}
