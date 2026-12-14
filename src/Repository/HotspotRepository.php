<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\DiagnosisCode;
use App\Model\Hotspot;
use App\Model\Side;

interface HotspotRepository
{
    /** @return list<Hotspot> every (cell, level) with a tracked death on the map, most deaths first */
    public function findSpots(int $userId, int $mapId, ?int $days, ?DiagnosisCode $issue, ?Side $side): array;

    /** @return list<array{code: ?string, deaths: int}> deaths per primary diagnosis (null = none), most frequent first */
    public function causeCounts(int $userId, int $mapId, ?int $days, ?Side $side): array;

    /** The user's first map by name with at least one tracked death, or null */
    public function firstMapWithDeaths(int $userId): ?string;
}
