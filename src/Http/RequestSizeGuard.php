<?php

declare(strict_types=1);

namespace App\Http;

final class RequestSizeGuard
{
    public function __construct(private readonly int $maxBytes)
    {
    }

    public static function fromIni(string $value): self
    {
        return new self(ini_parse_quantity($value));
    }

    // PHP drops $_POST and $_FILES when the body exceeds post_max_size; the header is all that is left to go by.
    public function check(string $method, ?string $contentLength): void
    {
        if ($method !== 'POST' || $this->maxBytes <= 0 || $contentLength === null || !ctype_digit($contentLength)) {
            return;
        }

        if ((int) $contentLength > $this->maxBytes) {
            throw new PayloadTooLarge();
        }
    }
}
