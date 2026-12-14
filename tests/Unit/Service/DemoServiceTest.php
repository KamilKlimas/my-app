<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Model\Demo;
use App\Model\DemoPlayer;
use App\Model\DemoStatus;
use App\Model\Outcome;
use App\Model\Side;
use App\Model\SteamId;
use App\Service\DemoService;
use App\Tests\Unit\Fixture\InMemoryDemoRepository;
use PHPUnit\Framework\TestCase;

final class DemoServiceTest extends TestCase
{
    private DemoService $service;

    protected function setUp(): void
    {
        $repository = new InMemoryDemoRepository();
        $repository->add($this->demo(1, 10, 'de_mirage'));
        $repository->add($this->demo(2, 10, 'de_inferno'));
        $repository->add($this->demo(3, 10, null));
        $repository->add($this->demo(4, 20, 'de_mirage'));
        $this->service = new DemoService($repository);
    }

    public function testListReturnsOnlyDemosOfThatUserNewestUploadFirst(): void
    {
        $this->assertSame([3, 2, 1], $this->ids($this->service->listFor(10, null, null)));
    }

    public function testListForUserWithoutDemosIsEmpty(): void
    {
        $this->assertSame([], $this->service->listFor(99, null, null));
    }

    public function testListFiltersByMapName(): void
    {
        $this->assertSame([1], $this->ids($this->service->listFor(10, 'de_mirage', null)));
    }

    public function testListFilterOnMapPlayedOnlyByOthersIsEmpty(): void
    {
        $this->assertSame([], $this->service->listFor(20, 'de_inferno', null));
    }

    public function testListWithWinKeepsOnlyDemosTheTrackedPlayerWon(): void
    {
        $this->assertSame([1], $this->ids($this->outcomeService()->listFor(10, null, Outcome::Win)));
    }

    public function testListWithLossKeepsOnlyDemosTheTrackedPlayerLost(): void
    {
        $this->assertSame([2], $this->ids($this->outcomeService()->listFor(10, null, Outcome::Loss)));
    }

    public function testListOutcomeLeavesOutDrawsAndDemosWithoutTrackedPlayer(): void
    {
        $service = $this->outcomeService();

        $this->assertNotContains(3, $this->ids($service->listFor(10, null, Outcome::Win)));
        $this->assertNotContains(3, $this->ids($service->listFor(10, null, Outcome::Loss)));
        $this->assertNotContains(5, $this->ids($service->listFor(10, null, Outcome::Win)));
        $this->assertNotContains(5, $this->ids($service->listFor(10, null, Outcome::Loss)));
    }

    public function testListOutcomeCombinesWithMapFilter(): void
    {
        $this->assertSame([], $this->outcomeService()->listFor(10, 'de_inferno', Outcome::Win));
    }

    public function testListWithoutOutcomeKeepsDrawsAndUntrackedDemos(): void
    {
        $this->assertSame([5, 3, 2, 1], $this->ids($this->outcomeService()->listFor(10, null, null)));
    }

    public function testTrackedPlayersAreKeyedByDemoAndSkipUntrackedDemos(): void
    {
        $players = $this->outcomeService()->trackedPlayersFor(10);

        $this->assertSame([1, 2, 3], array_keys($players));
        $this->assertSame([13, 16], [$players[2]->scoreOwn, $players[2]->scoreEnemy]);
    }

    public function testTrackedPlayersOfDemosOfOtherUsersAreNotIncluded(): void
    {
        $this->assertSame([], $this->outcomeService()->trackedPlayersFor(20));
    }

    public function testFindReturnsOwnDemo(): void
    {
        $this->assertSame(1, $this->service->findFor(10, 1)?->id);
    }

    public function testFindReturnsNullForDemoOfSomeoneElse(): void
    {
        $this->assertNull($this->service->findFor(10, 4));
    }

    public function testFindReturnsNullForUnknownId(): void
    {
        $this->assertNull($this->service->findFor(10, 999));
    }

    public function testTotalCountsOnlyOwnDemos(): void
    {
        $this->assertSame(3, $this->service->totalFor(10));
    }

    public function testMapNamesAreSortedUniqueAndSkipUnparsedDemos(): void
    {
        $this->assertSame(['de_inferno', 'de_mirage'], $this->service->mapNamesFor(10));
    }

    public function testMapNamesDoNotIncludeMapsOfOtherUsers(): void
    {
        $this->assertSame(['de_mirage'], $this->service->mapNamesFor(20));
    }

    public function testStatusOfReadyDemoHasProgressAndMap(): void
    {
        $this->assertSame(['status' => 'ready', 'progress' => 100, 'map' => 'de_mirage'], $this->service->statusFor(10, 1));
    }

    public function testStatusOfPendingDemoHasOnlyStatusAndProgress(): void
    {
        $service = $this->statusService(DemoStatus::Pending, 0, null);

        $this->assertSame(['status' => 'pending', 'progress' => 0], $service->statusFor(10, 7));
    }

    public function testStatusOfProcessingDemoReportsProgress(): void
    {
        $service = $this->statusService(DemoStatus::Processing, 40, null);

        $this->assertSame(['status' => 'processing', 'progress' => 40], $service->statusFor(10, 7));
    }

    public function testStatusOfFailedDemoCarriesErrorCode(): void
    {
        $service = $this->statusService(DemoStatus::Failed, 0, 'parse_error');

        $this->assertSame(['status' => 'failed', 'progress' => 0, 'errorCode' => 'parse_error'], $service->statusFor(10, 7));
    }

    public function testStatusOfFailedDemoWithoutCodeOmitsErrorCode(): void
    {
        $service = $this->statusService(DemoStatus::Failed, 0, null);

        $this->assertSame(['status' => 'failed', 'progress' => 0], $service->statusFor(10, 7));
    }

    public function testStatusOfReadyDemoWithoutMapOmitsMap(): void
    {
        $service = $this->statusService(DemoStatus::Ready, 100, null);

        $this->assertSame(['status' => 'ready', 'progress' => 100], $service->statusFor(10, 7));
    }

    public function testStatusOfDemoOfSomeoneElseIsNull(): void
    {
        $this->assertNull($this->service->statusFor(10, 4));
    }

    public function testStatusOfUnknownDemoIsNull(): void
    {
        $this->assertNull($this->service->statusFor(10, 999));
    }

    private function outcomeService(): DemoService
    {
        $repository = new InMemoryDemoRepository();
        $scores = [1 => [16, 10], 2 => [13, 16], 3 => [15, 15]];

        foreach ([1 => 'de_mirage', 2 => 'de_inferno', 3 => 'de_mirage', 5 => 'de_nuke'] as $id => $mapName) {
            $repository->add($this->demo($id, 10, $mapName));
        }

        foreach ($scores as $id => [$own, $enemy]) {
            $steamId = sprintf('765611980000000%02d', $id);
            $repository->addPlayer(new DemoPlayer($id, SteamId::fromInput($steamId), 'player', Side::Terrorist, $own, $enemy));
            $repository->trackPlayer($id, $steamId);
        }

        return new DemoService($repository);
    }

    private function statusService(DemoStatus $status, int $progress, ?string $errorCode): DemoService
    {
        $time = new \DateTimeImmutable('2026-10-06 21:40');
        $repository = new InMemoryDemoRepository();
        $repository->add(new Demo(7, 10, null, sprintf('demos/%032x.dem', 7), $status, $progress, $errorCode, null, $time, null, null, null, null));

        return new DemoService($repository);
    }

    /**
     * @param list<Demo> $demos
     * @return list<int>
     */
    private function ids(array $demos): array
    {
        return array_map(static fn (Demo $demo): int => $demo->id, $demos);
    }

    private function demo(int $id, int $userId, ?string $mapName): Demo
    {
        $time = new \DateTimeImmutable('2026-10-06 21:40');
        $uploaded = $time->modify("+{$id} minutes");

        return new Demo($id, $userId, $mapName, sprintf('demos/%032x.dem', $id), DemoStatus::Ready, 100, null, $time, $uploaded, $time, null, 24, 2_820);
    }
}
