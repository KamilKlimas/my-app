<?php

declare(strict_types=1);

namespace App\Http;

final class Query
{
    public function __construct(private readonly array $parameters)
    {
    }

    public function string(string $name, string $default): string
    {
        $value = $this->parameters[$name] ?? $default;

        if (!is_string($value)) {
            throw new BadRequest('Query parameter must be a string: ' . $name);
        }

        return $value;
    }

    public function optionalInt(string $name): ?int
    {
        if (!array_key_exists($name, $this->parameters)) {
            return null;
        }

        $value = $this->string($name, '');

        if (preg_match('/^\d{1,18}$/', $value) !== 1) {
            throw new BadRequest('Query parameter must be digits: ' . $name);
        }

        return (int) $value;
    }
}
