<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Map
{
    public function __construct(
        public int $id,
        public string $name,
        public float $posX,
        public float $posY,
        public float $scale,
        public ?string $radarImagePath,
        public ?float $lowerLevelMaxZ,
        public ?string $lowerRadarImagePath,
    ) {
    }
}
