<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Model\Demo;
use App\Model\DemoPlayer;
use App\Model\DemoStatus;
use App\Model\Outcome;
use App\Model\SteamId;
use App\Model\Tracking;
use App\Repository\DemoRepository;

final class InMemoryDemoRepository implements DemoRepository
{
    /** @var list<Demo> */
    private array $demos = [];

    /** @var list<DemoPlayer> */
    private array $players = [];

    /** @var array<int, Tracking> */
    private array $tracking = [];

    /** @var array<int, string> */
    private array $trackedSteamIds = [];

    public bool $failOnCreate = false;

    public function add(Demo $demo): void
    {
        $this->demos[] = $demo;
    }

    public function findForUser(int $userId, ?string $mapName, ?Outcome $outcome): array
    {
        $own = array_values(array_filter(
            $this->demos,
            fn (Demo $demo): bool => $demo->userId === $userId && ($mapName === null || $demo->mapName === $mapName)
                && ($outcome === null || $this->outcomeOf($userId, $demo->id) === $outcome),
        ));

        usort($own, static fn (Demo $a, Demo $b): int => [$b->uploadedAt, $b->id] <=> [$a->uploadedAt, $a->id]);

        return $own;
    }

    public function findOwned(int $userId, int $demoId): ?Demo
    {
        foreach ($this->demos as $demo) {
            if ($demo->id === $demoId && $demo->userId === $userId) {
                return $demo;
            }
        }

        return null;
    }

    public function countForUser(int $userId): int
    {
        return count($this->findForUser($userId, null, null));
    }

    public function countActiveForUser(int $userId): int
    {
        return count(array_filter(
            $this->findForUser($userId, null, null),
            static fn (Demo $demo): bool => $demo->status === DemoStatus::Pending || $demo->status === DemoStatus::Processing,
        ));
    }

    public function create(int $userId, string $filePath): int
    {
        if ($this->failOnCreate) {
            throw new \RuntimeException('insert failed');
        }

        $id = count($this->demos) + 1;
        $this->demos[] = new Demo(
            $id,
            $userId,
            null,
            $filePath,
            DemoStatus::Pending,
            0,
            null,
            null,
            new \DateTimeImmutable(),
            null,
            null,
            null,
            null,
        );

        return $id;
    }

    public function mapNamesForUser(int $userId): array
    {
        $names = [];

        foreach ($this->findForUser($userId, null, null) as $demo) {
            if ($demo->mapName !== null) {
                $names[$demo->mapName] = $demo->mapName;
            }
        }

        sort($names);

        return $names;
    }

    public function addPlayer(DemoPlayer $player): void
    {
        $this->players[] = $player;
    }

    public function setTracking(int $demoId, Tracking $tracking): void
    {
        $this->tracking[$demoId] = $tracking;
    }

    public function trackPlayer(int $demoId, string $steamId): void
    {
        $this->tracking[$demoId] = Tracking::Tracked;
        $this->trackedSteamIds[$demoId] = $steamId;
    }

    public function countReadyForUser(int $userId): int
    {
        return count(array_filter(
            $this->findForUser($userId, null, null),
            static fn (Demo $demo): bool => $demo->status === DemoStatus::Ready,
        ));
    }

    public function playersFor(int $userId, int $demoId): array
    {
        if ($this->findOwned($userId, $demoId) === null) {
            return [];
        }

        return array_values(array_filter($this->players, static fn (DemoPlayer $player): bool => $player->demoId === $demoId));
    }

    public function trackedPlayerFor(int $userId, int $demoId): ?DemoPlayer
    {
        foreach ($this->playersFor($userId, $demoId) as $player) {
            if ($player->steamId->value === ($this->trackedSteamIds[$demoId] ?? null)) {
                return $player;
            }
        }

        return null;
    }

    public function trackedPlayersForUser(int $userId): array
    {
        $players = [];

        foreach ($this->demos as $demo) {
            $player = $demo->status === DemoStatus::Ready ? $this->trackedPlayerFor($userId, $demo->id) : null;

            if ($player !== null) {
                $players[$demo->id] = $player;
            }
        }

        return $players;
    }

    private function outcomeOf(int $userId, int $demoId): ?Outcome
    {
        $player = $this->trackedPlayersForUser($userId)[$demoId] ?? null;

        return match (true) {
            $player === null || $player->scoreOwn === $player->scoreEnemy => null,
            $player->scoreOwn > $player->scoreEnemy => Outcome::Win,
            default => Outcome::Loss,
        };
    }

    public function trackingFor(int $userId, int $demoId): ?Tracking
    {
        return $this->findOwned($userId, $demoId) === null ? null : ($this->tracking[$demoId] ?? null);
    }

    public function setTrackedPlayer(int $userId, int $demoId, SteamId $steamId): bool
    {
        foreach ($this->playersFor($userId, $demoId) as $player) {
            if ($player->steamId->value === $steamId->value) {
                $this->trackPlayer($demoId, $steamId->value);

                return true;
            }
        }

        return false;
    }
}
