<?php

declare(strict_types=1);

namespace App\Service;

final class LocalDemoStorage implements DemoStorage
{
    public function __construct(private readonly string $root)
    {
    }

    public function store(string $uploadedTemporaryPath): string
    {
        $directory = $this->root . '/demos';

        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('Cannot create the demo storage directory');
        }

        $relativePath = 'demos/' . bin2hex(random_bytes(16)) . '.dem';

        if (!move_uploaded_file($uploadedTemporaryPath, $this->root . '/' . $relativePath)) {
            throw new \RuntimeException('Cannot move the uploaded demo into storage');
        }

        return $relativePath;
    }

    public function delete(string $relativePath): void
    {
        @unlink($this->root . '/' . $relativePath);
    }
}
