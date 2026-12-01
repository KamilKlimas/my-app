<?php

declare(strict_types=1);

namespace App;

enum Environment: string
{
    case Dev = 'dev';
    case Prod = 'prod';

    /** @param array<string, string> $env */
    public static function fromEnvironment(array $env): self
    {
        return self::tryFrom($env['APP_ENV'] ?? '')
            ?? throw new \RuntimeException('APP_ENV must be dev or prod');
    }

    public function loadsDemoAccounts(): bool
    {
        return $this === self::Dev;
    }
}
