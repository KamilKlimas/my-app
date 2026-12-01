<?php

declare(strict_types=1);

namespace App\Service;

interface DemoStorage
{
    /** @return string path relative to the storage root, e.g. demos/<32 hex>.dem */
    public function store(string $uploadedTemporaryPath): string;

    public function delete(string $relativePath): void;
}
