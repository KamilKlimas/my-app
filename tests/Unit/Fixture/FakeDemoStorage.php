<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Service\DemoStorage;

final class FakeDemoStorage implements DemoStorage
{
    /** @var list<string> */
    public array $stored = [];

    /** @var list<string> */
    public array $deleted = [];

    public function store(string $uploadedTemporaryPath): string
    {
        $relativePath = 'demos/' . str_repeat('a', 31) . count($this->stored) . '.dem';
        $this->stored[] = $relativePath;

        return $relativePath;
    }

    public function delete(string $relativePath): void
    {
        $this->deleted[] = $relativePath;
    }
}
