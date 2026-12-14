<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Http\UploadedFile;
use App\Model\Demo;
use App\Model\DemoStatus;
use App\Service\DemoUploadService;
use App\Service\UploadResult;
use App\Tests\Unit\Fixture\FakeDemoStorage;
use App\Tests\Unit\Fixture\InMemoryDemoRepository;
use PHPUnit\Framework\TestCase;

final class DemoUploadServiceTest extends TestCase
{
    private InMemoryDemoRepository $repository;
    private FakeDemoStorage $storage;
    private DemoUploadService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryDemoRepository();
        $this->storage = new FakeDemoStorage();
        $this->service = new DemoUploadService($this->repository, $this->storage);
    }

    public function testValidDemoIsStoredAndQueuedForTheUser(): void
    {
        $this->assertNull($this->service->upload(10, $this->file('valid.dem'))->errorCode);

        $demos = $this->repository->findForUser(10, null, null);
        $this->assertCount(1, $demos);
        $this->assertSame($this->storage->stored[0], $demos[0]->filePath);
        $this->assertSame(DemoStatus::Pending, $demos[0]->status);
    }

    public function testQueuedResultCarriesTheIdOfTheNewDemo(): void
    {
        $result = $this->service->upload(10, $this->file('valid.dem'));

        $this->assertSame($this->repository->findForUser(10, null, null)[0]->id, $result->demoId);
        $this->assertNull($result->errorCode);
    }

    public function testRejectedResultHasNoDemoId(): void
    {
        $result = $this->service->upload(10, $this->file('wrong-header.dem'));

        $this->assertNull($result->demoId);
        $this->assertRejectedWith('invalid_header', $result);
    }

    public function testEveryErrorCodeHasTextInBothCatalogues(): void
    {
        foreach (['pl', 'en'] as $language) {
            $messages = require dirname(__DIR__, 3) . '/lang/' . $language . '.php';

            foreach (DemoUploadService::ERROR_CODES as $code) {
                $this->assertArrayHasKey('upload.error.' . $code, $messages);
            }
        }
    }

    public function testStoredPathMatchesTheRelativeFormatOfTheDatabase(): void
    {
        $this->service->upload(10, $this->file('valid.dem'));

        $this->assertMatchesRegularExpression('#^demos/[0-9a-f]{32}\.dem$#', $this->storage->stored[0]);
    }

    public function testExtensionIsCheckedCaseInsensitively(): void
    {
        $this->assertNull($this->service->upload(10, $this->file('valid.dem', 'MATCH.DEM'))->errorCode);
    }

    public function testWrongExtensionIsRejectedAndNothingIsStored(): void
    {
        $this->assertRejectedWith('bad_extension', $this->service->upload(10, $this->file('valid.dem', 'match.txt')));
        $this->assertSame([], $this->storage->stored);
    }

    public function testNameWithoutExtensionIsRejected(): void
    {
        $this->assertRejectedWith('bad_extension', $this->service->upload(10, $this->file('valid.dem', 'dem')));
    }

    public function testTextFileRenamedToDemIsRejectedByMimeType(): void
    {
        $this->assertRejectedWith('bad_type', $this->service->upload(10, $this->file('not-a-demo.dem')));
        $this->assertSame([], $this->storage->stored);
    }

    public function testBinaryFileWithWrongHeaderIsRejected(): void
    {
        $this->assertRejectedWith('invalid_header', $this->service->upload(10, $this->file('wrong-header.dem')));
        $this->assertSame([], $this->repository->findForUser(10, null, null));
    }

    public function testEmptyFileIsRejected(): void
    {
        $this->assertRejectedWith('file_empty', $this->service->upload(10, $this->file('empty.dem', 'match.dem', 0)));
    }

    public function testFileOverTheLimitIsRejected(): void
    {
        $size = DemoUploadService::MAX_BYTES + 1;

        $this->assertRejectedWith('file_too_large', $this->service->upload(10, $this->file('valid.dem', 'match.dem', $size)));
    }

    public function testFileExactlyAtTheLimitIsAccepted(): void
    {
        $size = DemoUploadService::MAX_BYTES;

        $this->assertNull($this->service->upload(10, $this->file('valid.dem', 'match.dem', $size))->errorCode);
    }

    public function testPhpSizeErrorIsReportedAsTooLarge(): void
    {
        $file = new UploadedFile('match.dem', 0, '', UPLOAD_ERR_INI_SIZE);

        $this->assertRejectedWith('file_too_large', $this->service->upload(10, $file));
    }

    public function testMissingFileIsReported(): void
    {
        $file = new UploadedFile('', 0, '', UPLOAD_ERR_NO_FILE);

        $this->assertRejectedWith('no_file', $this->service->upload(10, $file));
    }

    public function testOtherPhpUploadErrorIsReportedAsFailedUpload(): void
    {
        $file = new UploadedFile('match.dem', 100, '', UPLOAD_ERR_PARTIAL);

        $this->assertRejectedWith('upload_failed', $this->service->upload(10, $file));
    }

    public function testUserAtTheActiveLimitCannotUploadMore(): void
    {
        $this->queueDemos(10, DemoUploadService::MAX_ACTIVE_DEMOS);

        $this->assertRejectedWith('too_many_active', $this->service->upload(10, $this->file('valid.dem')));
        $this->assertSame([], $this->storage->stored);
    }

    public function testActiveLimitOfAnotherUserDoesNotBlock(): void
    {
        $this->queueDemos(20, DemoUploadService::MAX_ACTIVE_DEMOS);

        $this->assertNull($this->service->upload(10, $this->file('valid.dem'))->errorCode);
    }

    public function testFinishedDemosDoNotCountTowardsTheActiveLimit(): void
    {
        for ($i = 1; $i <= DemoUploadService::MAX_ACTIVE_DEMOS; $i++) {
            $this->repository->add($this->finishedDemo($i));
        }

        $this->assertNull($this->service->upload(10, $this->file('valid.dem'))->errorCode);
    }

    public function testStoredFileIsDeletedWhenTheInsertFails(): void
    {
        $this->repository->failOnCreate = true;

        try {
            $this->service->upload(10, $this->file('valid.dem'));
            $this->fail('The insert failure should propagate');
        } catch (\RuntimeException) {
            $this->assertCount(1, $this->storage->stored);
            $this->assertSame($this->storage->stored, $this->storage->deleted);
        }
    }

    private function file(string $fixture, string $clientName = 'match.dem', ?int $size = null): UploadedFile
    {
        $path = dirname(__DIR__) . '/Fixture/' . $fixture;

        return new UploadedFile($clientName, $size ?? (int) filesize($path), $path, UPLOAD_ERR_OK);
    }

    private function queueDemos(int $userId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->repository->create($userId, 'demos/' . str_repeat('b', 32) . '.dem');
        }
    }

    private function finishedDemo(int $id): Demo
    {
        $now = new \DateTimeImmutable();

        return new Demo($id, 10, 'de_mirage', 'demos/' . str_repeat('c', 32) . '.dem', DemoStatus::Ready, 100, null, $now, $now, $now, null, 24, 2_820);
    }

    private function assertRejectedWith(string $code, UploadResult $result): void
    {
        $this->assertSame($code, $result->errorCode);
        $this->assertContains($code, DemoUploadService::ERROR_CODES);
    }
}
