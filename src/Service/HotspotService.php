<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\Query;
use App\Model\DiagnosisCode;
use App\Model\Hotspot;
use App\Model\Map;
use App\Repository\HotspotRepository;
use App\Repository\MapRepository;

final class HotspotService
{
    public const int TABLE_LIMIT = 10;

    public function __construct(
        private readonly HotspotRepository $hotspots,
        private readonly MapRepository $maps,
    ) {
    }

    /**
     * The page and the API read the filter the same way; without a valid map the first map with deaths is preferred.
     *
     * @param list<string> $ownedMaps
     */
    public function filterFor(int $userId, Query $query, array $ownedMaps): HotspotFilter
    {
        return HotspotFilter::fromQuery($query, $ownedMaps, $this->hotspots->firstMapWithDeaths($userId));
    }

    /**
     * spots: every spot (the radar), top: the first TABLE_LIMIT (the table); causes ignore the issue filter.
     *
     * @return array{
     *     map: ?Map,
     *     spots: list<array{cellX: int, cellY: int, level: int, deaths: int, trainable: bool, issue: ?DiagnosisCode, issueShare: int, x: float, y: float}>,
     *     top: list<array{cellX: int, cellY: int, level: int, deaths: int, trainable: bool, issue: ?DiagnosisCode, issueShare: int, x: float, y: float}>,
     *     totalDeaths: int,
     *     causes: list<array{code: DiagnosisCode, share: int}>
     * }
     */
    public function reportFor(int $userId, HotspotFilter $filter): array
    {
        $map = $filter->map === null ? null : $this->maps->findByName($filter->map);

        if ($map === null) {
            return ['map' => null, 'spots' => [], 'top' => [], 'totalDeaths' => 0, 'causes' => []];
        }

        $projection = new RadarProjection($map->posX, $map->posY, $map->scale);
        $spots = array_map(
            fn (Hotspot $spot): array => $this->spotView($spot, $projection),
            $this->hotspots->findSpots($userId, $map->id, $filter->days, $filter->issue, $filter->side),
        );

        return [
            'map' => $map,
            'spots' => $spots,
            'top' => array_slice($spots, 0, self::TABLE_LIMIT),
            'totalDeaths' => array_sum(array_column($spots, 'deaths')),
            'causes' => $this->causes($this->hotspots->causeCounts($userId, $map->id, $filter->days, $filter->side)),
        ];
    }

    /** @return array{cellX: int, cellY: int, level: int, deaths: int, trainable: bool, issue: ?DiagnosisCode, issueShare: int, x: float, y: float} */
    private function spotView(Hotspot $spot, RadarProjection $projection): array
    {
        $point = $projection->project(HotspotGrid::centre($spot->cellX), HotspotGrid::centre($spot->cellY));

        return [
            'cellX' => $spot->cellX,
            'cellY' => $spot->cellY,
            'level' => $spot->level,
            'deaths' => $spot->deaths,
            'trainable' => $spot->trainableDeaths > 0,
            'issue' => $spot->mainIssue,
            'issueShare' => $this->percent($spot->mainIssueDeaths, $spot->deaths),
            'x' => $point['x'],
            'y' => $point['y'],
        ];
    }

    /**
     * Shares of all deaths, undiagnosed ones included, so they may add up to less than 100.
     *
     * @param list<array{code: ?string, deaths: int}> $rows
     * @return list<array{code: DiagnosisCode, share: int}>
     */
    private function causes(array $rows): array
    {
        $total = array_sum(array_column($rows, 'deaths'));
        $causes = [];

        foreach ($rows as $row) {
            if ($row['code'] !== null) {
                $causes[] = ['code' => DiagnosisCode::from($row['code']), 'share' => $this->percent($row['deaths'], $total)];
            }
        }

        return $causes;
    }

    private function percent(int $part, int $whole): int
    {
        return $whole === 0 ? 0 : (int) round($part / $whole * 100);
    }
}
