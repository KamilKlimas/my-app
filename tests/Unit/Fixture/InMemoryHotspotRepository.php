<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Model\DiagnosisCode;
use App\Model\Hotspot;
use App\Model\Side;
use App\Repository\HotspotRepository;

final class InMemoryHotspotRepository implements HotspotRepository
{
    /** @var array<string, list<Hotspot>> */
    private array $spots = [];

    /** @var array<string, list<array{code: ?string, deaths: int}>> */
    private array $causes = [];

    /** @var array<int, string> */
    private array $firstMaps = [];

    /** @var list<array{days: ?int, issue: ?DiagnosisCode, side: ?Side}> */
    public array $spotQueries = [];

    /** @param list<Hotspot> $spots */
    public function setSpots(int $userId, int $mapId, array $spots): void
    {
        $this->spots[$userId . ':' . $mapId] = $spots;
    }

    /** @param list<array{code: ?string, deaths: int}> $rows */
    public function setCauses(int $userId, int $mapId, array $rows): void
    {
        $this->causes[$userId . ':' . $mapId] = $rows;
    }

    public function findSpots(int $userId, int $mapId, ?int $days, ?DiagnosisCode $issue, ?Side $side): array
    {
        $this->spotQueries[] = ['days' => $days, 'issue' => $issue, 'side' => $side];

        return $this->spots[$userId . ':' . $mapId] ?? [];
    }

    public function causeCounts(int $userId, int $mapId, ?int $days, ?Side $side): array
    {
        return $this->causes[$userId . ':' . $mapId] ?? [];
    }

    public function setFirstMapWithDeaths(int $userId, string $mapName): void
    {
        $this->firstMaps[$userId] = $mapName;
    }

    public function firstMapWithDeaths(int $userId): ?string
    {
        return $this->firstMaps[$userId] ?? null;
    }
}
