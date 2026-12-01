<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\PayloadTooLarge;
use App\Http\RequestSizeGuard;
use PHPUnit\Framework\TestCase;

final class RequestSizeGuardTest extends TestCase
{
    public function testPostLargerThanTheLimitIsRejected(): void
    {
        $this->expectException(PayloadTooLarge::class);

        RequestSizeGuard::fromIni('310M')->check('POST', (string) (310 * 1024 * 1024 + 1));
    }

    public function testPostExactlyAtTheLimitPasses(): void
    {
        RequestSizeGuard::fromIni('310M')->check('POST', (string) (310 * 1024 * 1024));

        $this->addToAssertionCount(1);
    }

    public function testGetIsNeverRejected(): void
    {
        RequestSizeGuard::fromIni('1K')->check('GET', '999999');

        $this->addToAssertionCount(1);
    }

    public function testPostWithoutContentLengthPasses(): void
    {
        RequestSizeGuard::fromIni('1K')->check('POST', null);

        $this->addToAssertionCount(1);
    }

    public function testPostWithMalformedContentLengthPasses(): void
    {
        RequestSizeGuard::fromIni('1K')->check('POST', 'abc');

        $this->addToAssertionCount(1);
    }

    public function testZeroMeansNoLimit(): void
    {
        RequestSizeGuard::fromIni('0')->check('POST', '99999999999');

        $this->addToAssertionCount(1);
    }

    public function testShorthandIsParsedByIniRules(): void
    {
        $guard = RequestSizeGuard::fromIni('2K');
        $guard->check('POST', '2048');

        $this->expectException(PayloadTooLarge::class);

        $guard->check('POST', '2049');
    }
}
