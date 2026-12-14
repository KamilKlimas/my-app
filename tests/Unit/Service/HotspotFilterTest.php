<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Http\BadRequest;
use App\Http\Query;
use App\Model\DiagnosisCode;
use App\Model\Side;
use App\Service\HotspotFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HotspotFilterTest extends TestCase
{
    private const array OWNED = ['de_inferno', 'de_mirage'];

    public static function invalidValues(): array
    {
        return [
            'unknown period' => [['days' => '14']],
            'period with suffix' => [['days' => '7days']],
            'mock issue key' => [['issue' => 'crosshair']],
            'upper case side' => [['side' => 'CT']],
        ];
    }

    public static function arrayParameters(): array
    {
        return [
            'map' => ['map'],
            'days' => ['days'],
            'issue' => ['issue'],
            'side' => ['side'],
        ];
    }

    public function testEmptyQueryGivesFirstOwnedMapAllTimeEveryIssueBothSides(): void
    {
        $filter = HotspotFilter::fromQuery(new Query([]), self::OWNED);

        $this->assertEquals(new HotspotFilter('de_inferno', null, null, null), $filter);
    }

    public function testValidValuesAreKept(): void
    {
        $query = new Query(['map' => 'de_mirage', 'days' => '90', 'issue' => 'moving_shot', 'side' => 't']);

        $filter = HotspotFilter::fromQuery($query, self::OWNED);

        $this->assertEquals(new HotspotFilter('de_mirage', 90, DiagnosisCode::MovingShot, Side::Terrorist), $filter);
    }

    public function testCtSideMapsToCounterTerrorist(): void
    {
        $this->assertSame(Side::CounterTerrorist, HotspotFilter::fromQuery(new Query(['side' => 'ct']), self::OWNED)->side);
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValueFallsBackToDefault(array $parameters): void
    {
        $filter = HotspotFilter::fromQuery(new Query($parameters), self::OWNED);

        $this->assertEquals(new HotspotFilter('de_inferno', null, null, null), $filter);
    }

    public function testMapTheUserHasNoDemosOnFallsBackToFirstOwnedMap(): void
    {
        $this->assertSame('de_inferno', HotspotFilter::fromQuery(new Query(['map' => 'de_nuke']), self::OWNED)->map);
    }

    public function testUserWithoutMapsGetsNoMap(): void
    {
        $this->assertNull(HotspotFilter::fromQuery(new Query(['map' => 'de_mirage']), [])->map);
    }

    #[DataProvider('arrayParameters')]
    public function testArrayParameterIsBadRequest(string $name): void
    {
        $this->expectException(BadRequest::class);

        HotspotFilter::fromQuery(new Query([$name => ['x']]), self::OWNED);
    }

    public function testQueryValuesOfDefaultFilterUseAllAndBoth(): void
    {
        $filter = new HotspotFilter('de_inferno', null, null, null);

        $this->assertSame(['map' => 'de_inferno', 'days' => 'all', 'issue' => 'all', 'side' => 'both'], $filter->queryValues());
    }

    public function testQueryValuesRoundTripThroughFromQuery(): void
    {
        $values = ['map' => 'de_mirage', 'days' => '90', 'issue' => 'crossfire', 'side' => 'ct'];

        $this->assertSame($values, HotspotFilter::fromQuery(new Query($values), self::OWNED)->queryValues());
    }

    public function testQueryValuesOfFilterWithoutMapGiveEmptyMap(): void
    {
        $this->assertSame('', HotspotFilter::fromQuery(new Query([]), [])->queryValues()['map']);
    }

    public function testEmptyQueryPrefersTheMapWithDeaths(): void
    {
        $this->assertSame('de_mirage', HotspotFilter::fromQuery(new Query([]), self::OWNED, 'de_mirage')->map);
    }

    public function testUnknownMapFallsBackToThePreferredMap(): void
    {
        $this->assertSame('de_mirage', HotspotFilter::fromQuery(new Query(['map' => 'de_nuke']), self::OWNED, 'de_mirage')->map);
    }

    public function testExplicitOwnedMapWinsOverThePreferredMap(): void
    {
        $this->assertSame('de_inferno', HotspotFilter::fromQuery(new Query(['map' => 'de_inferno']), self::OWNED, 'de_mirage')->map);
    }

    public function testPreferredMapTheUserDoesNotOwnFallsBackToFirstOwnedMap(): void
    {
        $this->assertSame('de_inferno', HotspotFilter::fromQuery(new Query([]), self::OWNED, 'de_nuke')->map);
    }
}
