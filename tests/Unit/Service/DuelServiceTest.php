<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Model\Demo;
use App\Model\DemoPlayer;
use App\Model\DemoStatus;
use App\Model\DiagnosisCode;
use App\Model\Duel;
use App\Model\DuelRadar;
use App\Model\Map;
use App\Model\Position;
use App\Model\RadarPoint;
use App\Model\RoundDeath;
use App\Model\Side;
use App\Model\SkippedDuel;
use App\Model\SkipReason;
use App\Model\SteamId;
use App\Model\Tracking;
use App\Service\DuelService;
use App\Tests\Unit\Fixture\InMemoryDemoRepository;
use App\Tests\Unit\Fixture\InMemoryDuelRepository;
use App\Tests\Unit\Fixture\InMemoryMapRepository;
use App\Tests\Unit\Fixture\InMemoryPatternRepository;
use PHPUnit\Framework\TestCase;

final class DuelServiceTest extends TestCase
{
    private const string PLAYER = '76561198000000001';
    private const string OTHER_PLAYER = '76561198000000002';

    private const int MIRAGE = 5;

    private InMemoryDuelRepository $duels;
    private InMemoryDemoRepository $demos;
    private InMemoryPatternRepository $patterns;
    private DuelService $service;

    protected function setUp(): void
    {
        $this->duels = new InMemoryDuelRepository();
        $this->demos = new InMemoryDemoRepository();
        $this->demos->add($this->demo(1, 10, DemoStatus::Ready));
        $this->demos->add($this->demo(2, 10, DemoStatus::Ready));
        $this->demos->add($this->demo(3, 10, DemoStatus::Failed));
        $this->demos->add($this->demo(4, 20, DemoStatus::Ready));
        $this->patterns = new InMemoryPatternRepository();
        $maps = new InMemoryMapRepository();
        $maps->add(new Map(self::MIRAGE, 'de_mirage', -3230.0, 1713.0, 5.0, 'images/radars/de_mirage.webp', null));
        $this->service = new DuelService($this->duels, $this->demos, $this->patterns, $maps);
    }

    public function testSelectDuelWithoutIdPicksFirstTrainableDuel(): void
    {
        $duels = [$this->duel(1, false), $this->duel(2, true), $this->duel(3, true)];

        $this->assertSame(2, $this->service->selectDuel($duels, null)?->id);
    }

    public function testSelectDuelWithoutIdFallsBackToFirstDuelWhenNoneIsTrainable(): void
    {
        $duels = [$this->duel(1, false), $this->duel(2, false)];

        $this->assertSame(1, $this->service->selectDuel($duels, null)?->id);
    }

    public function testSelectDuelWithoutIdOnEmptyListIsNull(): void
    {
        $this->assertNull($this->service->selectDuel([], null));
    }

    public function testSelectDuelWithIdPicksThatDuelEvenWhenNotTrainable(): void
    {
        $duels = [$this->duel(1, true), $this->duel(2, false)];

        $this->assertSame(2, $this->service->selectDuel($duels, 2)?->id);
    }

    public function testSelectDuelWithIdOutsideTheListIsNullInsteadOfFallingBack(): void
    {
        $duels = [$this->duel(1, true)];

        $this->assertNull($this->service->selectDuel($duels, 99));
    }

    public function testDuelsForReturnsDuelsOfThatDemo(): void
    {
        $this->duels->add(10, $this->duel(1, true, 1));
        $this->duels->add(10, $this->duel(2, true, 2));

        $this->assertSame([1], array_map(static fn (Duel $duel): int => $duel->id, $this->service->duelsFor(10, 1)));
    }

    public function testSkippedForReturnsSkippedDuelsOfThatDemoWithTheTrackedFlag(): void
    {
        $own = new SkippedDuel(21, 148060, SkipReason::TickGap, 147990, true);
        $teammate = new SkippedDuel(21, 148200, SkipReason::PlayerMissing, 148130, false);
        $this->duels->addSkipped(10, 1, $own);
        $this->duels->addSkipped(10, 1, $teammate);
        $this->duels->addSkipped(10, 2, new SkippedDuel(3, 9000, SkipReason::TickGap, 8990, true));

        $this->assertSame([$own, $teammate], $this->service->skippedFor(10, 1));
    }

    public function testSkippedForAnotherUsersDemoIsEmpty(): void
    {
        $this->duels->addSkipped(20, 4, new SkippedDuel(3, 9000, SkipReason::TickGap, 8990, true));

        $this->assertSame([], $this->service->skippedFor(10, 4));
    }

    public function testTrackingForPassesTheRepositoryAnswerThrough(): void
    {
        $this->demos->setTracking(1, Tracking::NotInDemo);

        $this->assertSame(Tracking::NotInDemo, $this->service->trackingFor(10, 1));
    }

    public function testTrackingForAnotherUsersDemoIsNull(): void
    {
        $this->demos->setTracking(4, Tracking::Tracked);

        $this->assertNull($this->service->trackingFor(10, 4));
    }

    public function testChoosePlayerFromTheDemoSucceeds(): void
    {
        $this->demos->addPlayer($this->player(1, self::PLAYER));

        $this->assertTrue($this->service->choosePlayer(10, 1, SteamId::fromInput(self::PLAYER)));
    }

    public function testChoosePlayerNotInTheDemoIsRejected(): void
    {
        $this->demos->addPlayer($this->player(1, self::PLAYER));

        $this->assertFalse($this->service->choosePlayer(10, 1, SteamId::fromInput(self::OTHER_PLAYER)));
    }

    public function testTrackedPlayerForReturnsTheTrackedPlayerOfThatDemo(): void
    {
        $this->demos->addPlayer($this->player(1, self::PLAYER));
        $this->demos->addPlayer($this->player(1, self::OTHER_PLAYER));
        $this->demos->trackPlayer(1, self::OTHER_PLAYER);

        $this->assertSame(self::OTHER_PLAYER, $this->service->trackedPlayerFor(10, 1)?->steamId->value);
    }

    public function testTrackedPlayerForDemoWithoutTrackedPlayerIsNull(): void
    {
        $this->demos->addPlayer($this->player(1, self::PLAYER));

        $this->assertNull($this->service->trackedPlayerFor(10, 1));
    }

    public function testTrackedPlayerForAnotherUsersDemoIsNull(): void
    {
        $this->demos->addPlayer($this->player(4, self::PLAYER));
        $this->demos->trackPlayer(4, self::PLAYER);

        $this->assertNull($this->service->trackedPlayerFor(10, 4));
    }

    public function testRepeatsForKeepsDuelsThatRepeatAtLeastTwice(): void
    {
        $this->patterns->setRepeats(10, 1, [5 => 2, 6 => 4]);

        $this->assertSame([5 => 2, 6 => 4], $this->service->repeatsFor(10, 1));
    }

    public function testRepeatsForDropsDuelsSeenOnlyOnce(): void
    {
        $this->patterns->setRepeats(10, 1, [5 => 1, 6 => 3]);

        $this->assertSame([6 => 3], $this->service->repeatsFor(10, 1));
    }

    public function testRepeatsForDemoWithoutPatternsIsEmpty(): void
    {
        $this->assertSame([], $this->service->repeatsFor(10, 1));
    }

    public function testStatsCountReadyDemosAndSumAllPrimaryCodes(): void
    {
        $this->demos->setTracking(1, Tracking::Tracked);
        $this->demos->setTracking(2, Tracking::NotInDemo);
        $this->duels->setPrimaryCounts(10, [
            ['code' => 'not_visible', 'lost' => 5, 'trainable' => 0],
            ['code' => 'moving_shot', 'lost' => 3, 'trainable' => 3],
            ['code' => null, 'lost' => 2, 'trainable' => 2],
        ]);

        $stats = $this->service->statsFor(10);

        $this->assertSame([2, 1, 10, 5], [$stats->demosAnalysed, $stats->trackedDemos, $stats->lostDuels, $stats->trainableDuels]);
        $this->assertSame(['not_visible' => 5, 'moving_shot' => 3], $stats->primaryCounts);
    }

    public function testStatsForUserWithoutDuelsAreZero(): void
    {
        $stats = $this->service->statsFor(99);

        $this->assertSame([0, 0, 0, 0, []], [$stats->demosAnalysed, $stats->trackedDemos, $stats->lostDuels, $stats->trainableDuels, $stats->primaryCounts]);
        $this->assertNull($stats->topIssue());
    }

    public function testStatsTopIssueIsTheMostFrequentPrimaryCode(): void
    {
        $this->duels->setPrimaryCounts(10, [
            ['code' => 'moving_shot', 'lost' => 3, 'trainable' => 3],
            ['code' => 'crosshair_off', 'lost' => 1, 'trainable' => 1],
        ]);

        $this->assertSame(DiagnosisCode::MovingShot, $this->service->statsFor(10)->topIssue()['code'] ?? null);
    }

    public function testLostCountsAreGroupedPerDemoOfThatUser(): void
    {
        $this->duels->add(10, $this->duel(1, true, 1));
        $this->duels->add(10, $this->duel(2, false, 1));
        $this->duels->add(10, $this->duel(3, true, 2));
        $this->duels->add(20, $this->duel(4, true, 4));

        $this->assertSame([1 => 2, 2 => 1], $this->service->lostCountsFor(10));
    }

    public function testLostCountsForUserWithoutDuelsAreEmpty(): void
    {
        $this->duels->add(20, $this->duel(4, true, 4));

        $this->assertSame([], $this->service->lostCountsFor(10));
    }

    public function testRadarProjectsYouAtFirstContactWithItsYaw(): void
    {
        $this->duels->addRadar(10, 7, $this->radar(new RadarPoint(-670.0, 433.0, 0), 45.0));

        $radar = $this->service->radarFor(10, 7);

        $this->assertSame('de_mirage', $radar['map']->name);
        $this->assertEqualsWithDelta(['x' => 0.5, 'y' => 0.25, 'level' => 0, 'yaw' => 45.0], $radar['you'], 1e-9);
        $this->assertTrue($radar['trainable']);
    }

    public function testRadarWithoutContactPutsYouAtTheDeathWithoutYaw(): void
    {
        $this->duels->addRadar(10, 7, $this->radar(null, null));

        $radar = $this->service->radarFor(10, 7);

        $this->assertEqualsWithDelta(['x' => 0.0, 'y' => 0.0, 'level' => 1, 'yaw' => null], $radar['you'], 1e-9);
        $this->assertSame($radar['death'], ['x' => $radar['you']['x'], 'y' => $radar['you']['y'], 'level' => 1]);
    }

    public function testRadarProjectsKillerAndOtherDeathsWithTheirSidesAndLevels(): void
    {
        $this->duels->addRadar(10, 7, $this->radar(null, null));

        $radar = $this->service->radarFor(10, 7);

        $this->assertEqualsWithDelta(['x' => 1.0, 'y' => 1.0, 'level' => 0], $radar['killer'], 1e-9);
        $this->assertEqualsWithDelta(
            [['side' => Side::Terrorist, 'x' => 0.5, 'y' => 0.5, 'level' => 1]],
            $radar['otherDeaths'],
            1e-9,
        );
    }

    public function testRadarOfAnotherUsersDuelIsNull(): void
    {
        $this->duels->addRadar(20, 7, $this->radar(null, null));

        $this->assertNull($this->service->radarFor(10, 7));
    }

    public function testRadarOfDuelOnUnknownMapIsNull(): void
    {
        $this->duels->addRadar(10, 7, $this->radar(null, null, mapId: 99));

        $this->assertNull($this->service->radarFor(10, 7));
    }

    private function radar(?RadarPoint $contact, ?float $yaw, int $mapId = self::MIRAGE): DuelRadar
    {
        return new DuelRadar(
            $mapId,
            $contact !== null,
            $contact,
            $yaw,
            new RadarPoint(1890.0, -3407.0, 0),
            new RadarPoint(-3230.0, 1713.0, 1),
            [new RoundDeath(Side::Terrorist, new RadarPoint(-670.0, -847.0, 1))],
        );
    }

    private function demo(int $id, int $userId, DemoStatus $status): Demo
    {
        $time = new \DateTimeImmutable('2026-12-01 20:00');
        $failed = $status === DemoStatus::Failed;

        return new Demo($id, $userId, 'de_mirage', sprintf('demos/%032x.dem', $id), $status, $failed ? 50 : 100, $failed ? 'parse_error' : null, null, $time, $time, null, 24, 2_820);
    }

    private function duel(int $id, bool $trainable, int $demoId = 1): Duel
    {
        $here = new Position(0.0, 0.0, 0.0);

        return new Duel(
            $id, $demoId, $id, SteamId::fromInput(self::PLAYER), SteamId::fromInput(self::OTHER_PLAYER), Side::Terrorist, 1000 * $id,
            null, $here, $here, 0, 'AK-47', 'awp', null, null, false, 1, $trainable, [],
        );
    }

    private function player(int $demoId, string $steamId): DemoPlayer
    {
        return new DemoPlayer($demoId, SteamId::fromInput($steamId), 'player', Side::Terrorist, 13, 9);
    }
}
