<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Http\Query;
use App\Model\DiagnosisCode;
use App\Model\Hotspot;
use App\Model\Map;
use App\Model\Side;
use App\Service\HotspotFilter;
use App\Service\HotspotService;
use App\Tests\Unit\Fixture\InMemoryHotspotRepository;
use App\Tests\Unit\Fixture\InMemoryMapRepository;
use PHPUnit\Framework\TestCase;

final class HotspotServiceTest extends TestCase
{
    private const int USER = 10;
    private const int OTHER_USER = 20;
    private const int MIRAGE = 5;

    private InMemoryHotspotRepository $hotspots;
    private HotspotService $service;

    protected function setUp(): void
    {
        $maps = new InMemoryMapRepository();
        $maps->add(new Map(self::MIRAGE, 'de_mirage', -3230.0, 1713.0, 5.0, null, null, null));
        $this->hotspots = new InMemoryHotspotRepository();
        $this->service = new HotspotService($this->hotspots, $maps);
    }

    public function testSpotCentreIsProjectedToImageFractions(): void
    {
        $this->hotspots->setSpots(self::USER, self::MIRAGE, [$this->spot(0, 0, 3)]);

        $spot = $this->report()['spots'][0];

        $this->assertEqualsWithDelta(3358.0 / 5120.0, $spot['x'], 1e-9);
        $this->assertEqualsWithDelta(1585.0 / 5120.0, $spot['y'], 1e-9);
    }

    public function testMainIssueShareIsPercentOfTheSpotsDeaths(): void
    {
        $this->hotspots->setSpots(self::USER, self::MIRAGE, [$this->spot(0, 0, 3, mainIssueDeaths: 2)]);

        $spot = $this->report()['spots'][0];

        $this->assertSame(DiagnosisCode::CrosshairOff, $spot['issue']);
        $this->assertSame(67, $spot['issueShare']);
    }

    public function testSpotWithoutDiagnosisHasNoIssueAndZeroShare(): void
    {
        $this->hotspots->setSpots(self::USER, self::MIRAGE, [new Hotspot(0, 0, 0, 2, 0, null, 0)]);

        $spot = $this->report()['spots'][0];

        $this->assertNull($spot['issue']);
        $this->assertSame(0, $spot['issueShare']);
        $this->assertFalse($spot['trainable']);
    }

    public function testLevelOfTheSpotIsKept(): void
    {
        $this->hotspots->setSpots(self::USER, self::MIRAGE, [$this->spot(2, -3, 2, level: 1)]);

        $this->assertSame(1, $this->report()['spots'][0]['level']);
    }

    public function testTableShowsOnlyTheFirstSpotsWhileRadarGetsAllAndTotalCountsAll(): void
    {
        $spots = array_map(fn (int $i): Hotspot => $this->spot($i, 0, 1), range(1, HotspotService::TABLE_LIMIT + 2));
        $this->hotspots->setSpots(self::USER, self::MIRAGE, $spots);

        $report = $this->report();

        $this->assertCount(HotspotService::TABLE_LIMIT + 2, $report['spots']);
        $this->assertCount(HotspotService::TABLE_LIMIT, $report['top']);
        $this->assertSame(HotspotService::TABLE_LIMIT + 2, $report['totalDeaths']);
    }

    public function testCauseSharesCountUndiagnosedDeathsInTheWhole(): void
    {
        $this->hotspots->setCauses(self::USER, self::MIRAGE, [
            ['code' => 'crosshair_off', 'deaths' => 2],
            ['code' => null, 'deaths' => 1],
            ['code' => 'flashed', 'deaths' => 1],
        ]);

        $this->assertSame(
            [['code' => DiagnosisCode::CrosshairOff, 'share' => 50], ['code' => DiagnosisCode::Flashed, 'share' => 25]],
            $this->report()['causes'],
        );
    }

    public function testFilterValuesReachTheRepository(): void
    {
        $this->service->reportFor(self::USER, new HotspotFilter('de_mirage', 7, DiagnosisCode::Flashed, Side::Terrorist));

        $this->assertSame([['days' => 7, 'issue' => DiagnosisCode::Flashed, 'side' => Side::Terrorist]], $this->hotspots->spotQueries);
    }

    public function testOtherUsersSpotsAreNotInTheReport(): void
    {
        $this->hotspots->setSpots(self::OTHER_USER, self::MIRAGE, [$this->spot(0, 0, 4)]);

        $report = $this->report();

        $this->assertSame([], $report['spots']);
        $this->assertSame(0, $report['totalDeaths']);
    }

    public function testNoMapGivesAnEmptyReportWithoutQueryingSpots(): void
    {
        $report = $this->service->reportFor(self::USER, new HotspotFilter(null, null, null, null));

        $this->assertNull($report['map']);
        $this->assertSame([], $report['spots']);
        $this->assertSame([], $this->hotspots->spotQueries);
    }

    public function testUnknownMapNameGivesAnEmptyReport(): void
    {
        $this->assertNull($this->service->reportFor(self::USER, new HotspotFilter('de_vertigo', null, null, null))['map']);
    }

    private function report(): array
    {
        return $this->service->reportFor(self::USER, new HotspotFilter('de_mirage', null, null, null));
    }

    private function spot(int $cellX, int $cellY, int $deaths, int $level = 0, int $mainIssueDeaths = 1): Hotspot
    {
        return new Hotspot($cellX, $cellY, $level, $deaths, 1, DiagnosisCode::CrosshairOff, $mainIssueDeaths);
    }

    public function testFilterWithoutMapPrefersTheUsersFirstMapWithDeaths(): void
    {
        $this->hotspots->setFirstMapWithDeaths(self::USER, 'de_nuke');

        $filter = $this->service->filterFor(self::USER, new Query([]), ['de_mirage', 'de_nuke']);

        $this->assertSame('de_nuke', $filter->map);
    }

    public function testFilterIgnoresAnotherUsersFirstMapWithDeaths(): void
    {
        $this->hotspots->setFirstMapWithDeaths(self::OTHER_USER, 'de_nuke');

        $filter = $this->service->filterFor(self::USER, new Query([]), ['de_mirage', 'de_nuke']);

        $this->assertSame('de_mirage', $filter->map);
    }

    public function testFilterFallsBackToDefaultsForUnknownValues(): void
    {
        $query = new Query(['map' => 'de_vertigo', 'days' => '5', 'issue' => 'lag', 'side' => 'spectator']);

        $filter = $this->service->filterFor(self::USER, $query, ['de_mirage']);

        $this->assertSame(['map' => 'de_mirage', 'days' => 'all', 'issue' => 'all', 'side' => 'both'], $filter->queryValues());
    }
}
