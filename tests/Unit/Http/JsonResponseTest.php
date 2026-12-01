<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\BadRequest;
use App\Http\Forbidden;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\NotFound;
use App\Http\PayloadTooLarge;
use App\Http\ServiceUnavailable;
use App\Http\Unauthorized;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonResponseTest extends TestCase
{
    public static function errorsWithCode(): array
    {
        return [
            'bad request' => [new BadRequest(), 'bad_request', 400],
            'unauthorized' => [new Unauthorized(), 'unauthorized', 401],
            'forbidden' => [new Forbidden(), 'forbidden', 403],
            'not found' => [new NotFound(), 'not_found', 404],
            'payload too large' => [new PayloadTooLarge(), 'payload_too_large', 413],
            'service unavailable' => [new ServiceUnavailable(), 'service_unavailable', 503],
        ];
    }

    #[DataProvider('errorsWithCode')]
    public function testErrorBodyHasCodeAndStatus(HttpException $error, string $code, int $status): void
    {
        $this->assertSame(['error' => ['code' => $code, 'status' => $status]], JsonResponse::errorBody($error));
    }

    public function testErrorBodyForStatusWithoutCodeThrows(): void
    {
        $error = new class extends HttpException {
            public function statusCode(): int
            {
                return 418;
            }
        };

        $this->expectException(\LogicException::class);
        JsonResponse::errorBody($error);
    }

    public function testRejectionBodyCarriesTheDomainCodeAndStatus422(): void
    {
        $this->assertSame(
            ['error' => ['code' => 'invalid_header', 'status' => 422]],
            JsonResponse::rejectionBody('invalid_header'),
        );
    }

    public function testEncodeWritesDataEnvelopeAsCompactJson(): void
    {
        $body = ['data' => ['status' => 'pending', 'progress' => 0]];

        $this->assertSame('{"data":{"status":"pending","progress":0}}', JsonResponse::encode($body));
    }

    public function testEncodeThrowsOnInvalidUtf8(): void
    {
        $this->expectException(\JsonException::class);
        JsonResponse::encode(['a' => "\xB1"]);
    }
}
