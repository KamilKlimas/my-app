<?php

declare(strict_types=1);

namespace App\Http;

final class JsonResponse
{
    private const ERROR_CODES = [
        400 => 'bad_request',
        401 => 'unauthorized',
        403 => 'forbidden',
        404 => 'not_found',
        413 => 'payload_too_large',
        503 => 'service_unavailable',
    ];

    /** @param array<string, mixed> $data */
    public function sendData(array $data): void
    {
        $this->send(200, ['data' => $data]);
    }

    /** @param array<string, mixed> $data */
    public function sendAccepted(array $data): void
    {
        $this->send(202, ['data' => $data]);
    }

    public function sendRejected(string $code): void
    {
        $this->send(422, self::rejectionBody($code));
    }

    public function sendError(HttpException $error): void
    {
        $this->send($error->statusCode(), self::errorBody($error));
    }

    /** @return array{error: array{code: string, status: int}} */
    public static function errorBody(HttpException $error): array
    {
        $status = $error->statusCode();

        $code = self::ERROR_CODES[$status]
            ?? throw new \LogicException('No JSON error code for status ' . $status);

        return ['error' => ['code' => $code, 'status' => $status]];
    }

    /** @return array{error: array{code: string, status: int}} a well-formed request the rules refuse (422) */
    public static function rejectionBody(string $code): array
    {
        return ['error' => ['code' => $code, 'status' => 422]];
    }

    /** @param array<string, mixed> $body */
    public static function encode(array $body): string
    {
        return json_encode($body, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $body */
    private function send(int $status, array $body): void
    {
        $json = self::encode($body);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo $json;
    }
}
