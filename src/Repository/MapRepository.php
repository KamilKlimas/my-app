<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Map;

interface MapRepository
{
    public function findByName(string $name): ?Map;

    public function findById(int $id): ?Map;
}
