<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Demo;
use App\Model\DemoPlayer;
use App\Model\DemoStatus;
use App\Model\Outcome;
use App\Repository\DemoRepository;

final class DemoService
{
    public function __construct(private readonly DemoRepository $demos)
    {
    }

    /** @return list<Demo> */
    public function listFor(int $userId, ?string $mapName, ?Outcome $outcome): array
    {
        return $this->demos->findForUser($userId, $mapName, $outcome);
    }

    /** @return array<int, DemoPlayer> demo id => the tracked player, for the score column */
    public function trackedPlayersFor(int $userId): array
    {
        return $this->demos->trackedPlayersForUser($userId);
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
