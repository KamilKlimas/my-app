<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\BadRequest;
use App\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

final class UploadedFileTest extends TestCase
{
    public function testSingleFileEntryIsRead(): void
    {
        $files = ['demo' => ['name' => 'a.dem', 'type' => 'x', 'tmp_name' => '/tmp/p', 'error' => 0, 'size' => 12]];

        $file = UploadedFile::fromFiles($files, 'demo');

        $this->assertSame(['a.dem', 12, '/tmp/p', UPLOAD_ERR_OK], [$file->clientName, $file->size, $file->temporaryPath, $file->error]);
    }

    public function testMissingFieldBecomesNoFileError(): void
    {
        $this->assertSame(UPLOAD_ERR_NO_FILE, UploadedFile::fromFiles([], 'demo')->error);
    }

    public function testArrayFieldIsBadRequest(): void
    {
        $files = ['demo' => ['name' => ['a.dem'], 'type' => ['x'], 'tmp_name' => ['/tmp/p'], 'error' => [0], 'size' => [12]]];

        $this->expectException(BadRequest::class);

        UploadedFile::fromFiles($files, 'demo');
    }

    public function testNonArrayFieldIsBadRequest(): void
    {
        $this->expectException(BadRequest::class);

        UploadedFile::fromFiles(['demo' => 'a.dem'], 'demo');
    }
}
