<?php

declare(strict_types=1);

namespace App\Model;

/** A world position (x, y) with its map level (D10), as the radar needs it. */
final readonly class RadarPoint
{
    public function __construct(
        public float $x,
        public float $y,
        public int $level,
    ) {
    }
}
