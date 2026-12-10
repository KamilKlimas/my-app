<?php

declare(strict_types=1);

namespace App\Service;

final readonly class RadarProjection
{
    public const IMAGE_SIZE = 1024;

    public function __construct(
        private float $posX,
        private float $posY,
        private float $scale,
    ) {
        if (!is_finite($posX) || !is_finite($posY) || !is_finite($scale)) {
            throw new \InvalidArgumentException('Radar calibration must be finite');
        }
        if ($scale <= 0.0) {
            throw new \InvalidArgumentException('Radar scale must be positive: ' . $scale);
        }
    }

    /** @return array{x: float, y: float} */
    public function project(float $worldX, float $worldY): array
    {
        return [
            'x' => ($worldX - $this->posX) / $this->scale / self::IMAGE_SIZE,
            'y' => ($this->posY - $worldY) / $this->scale / self::IMAGE_SIZE,
        ];
    }
}
