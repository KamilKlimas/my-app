<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiPathTest extends TestCase
{
    public static function apiUris(): array
    {
        return [
            'status route' => ['/api/demos/1/status'],
            'unknown api path' => ['/api/nothing'],
            'with query string' => ['/api/demos/1/status?x=1'],
        ];
    }

    public static function pageUris(): array
    {
        return [
            'root' => ['/'],
            'demos page' => ['/demos'],
            'api without slash' => ['/api'],
            'longer first segment' => ['/apiary/demos'],
            'api deeper in the path' => ['/demos/api/1'],
            'api only in the query' => ['/demos?next=/api/x'],
        ];
    }

    #[DataProvider('apiUris')]
    public function testApiUriIsRecognised(string $uri): void
    {
        $this->assertTrue(ApiPath::matches($uri));
    }

    #[DataProvider('pageUris')]
    public function testPageUriIsNotApi(string $uri): void
    {
        $this->assertFalse(ApiPath::matches($uri));
    }
}
