<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Model\Demo;
use App\Model\DemoStatus;
use App\Repository\DemoRepository;

final class InMemoryDemoRepository implements DemoRepository
{
    /** @var list<Demo> */
    private array $demos = [];

    public bool $failOnCreate = false;

    public function add(Demo $demo): void
    {
        $this->demos[] = $demo;
    }

    public function findForUser(int $userId, ?string $mapName): array
    {
        $own = array_values(array_filter(
            $this->demos,
            static fn (Demo $demo): bool => $demo->userId === $userId && ($mapName === null || $demo->mapName === $mapName),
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
        return count($this->findForUser($userId, null));
    }

    public function countActiveForUser(int $userId): int
    {
        return count(array_filter(
            $this->findForUser($userId, null),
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
        );

        return $id;
    }

    public function mapNamesForUser(int $userId): array
    {
        $names = [];

        foreach ($this->findForUser($userId, null) as $demo) {
            if ($demo->mapName !== null) {
                $names[$demo->mapName] = $demo->mapName;
            }
        }

        sort($names);

        return $names;
    }
}
