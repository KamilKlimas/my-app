<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Model\Demo;
use App\Model\DemoStatus;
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
        $this->assertSame([3, 2, 1], $this->ids($this->service->listFor(10, null)));
    }

    public function testListForUserWithoutDemosIsEmpty(): void
    {
        $this->assertSame([], $this->service->listFor(99, null));
    }

    public function testListFiltersByMapName(): void
    {
        $this->assertSame([1], $this->ids($this->service->listFor(10, 'de_mirage')));
    }

    public function testListFilterOnMapPlayedOnlyByOthersIsEmpty(): void
    {
        $this->assertSame([], $this->service->listFor(20, 'de_inferno'));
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

        return new Demo($id, $userId, $mapName, sprintf('demos/%032x.dem', $id), DemoStatus::Ready, 100, null, $time, $uploaded, $time);
    }
}
