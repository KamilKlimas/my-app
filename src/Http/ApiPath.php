<?php

declare(strict_types=1);

namespace App\Http;

final class ApiPath
{
    private const PREFIX = '/api/';

    public static function matches(string $uri): bool
    {
        return str_starts_with(parse_url($uri, PHP_URL_PATH) ?: '/', self::PREFIX);
    }
}
