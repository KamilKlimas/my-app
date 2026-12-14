<?php

declare(strict_types=1);

namespace App\Tests\Unit\Fixture;

use App\Model\Map;
use App\Repository\MapRepository;

final class InMemoryMapRepository implements MapRepository
{
    /** @var array<string, Map> */
    private array $maps = [];

    public function add(Map $map): void
    {
        $this->maps[$map->name] = $map;
    }

    public function findByName(string $name): ?Map
    {
        return $this->maps[$name] ?? null;
    }

    public function findById(int $id): ?Map
    {
        foreach ($this->maps as $map) {
            if ($map->id === $id) {
                return $map;
            }
        }

        return null;
    }
}
