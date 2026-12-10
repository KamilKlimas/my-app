<?php

declare(strict_types=1);

namespace App\Model;

final readonly class ViewAngle
{
    public function __construct(
        public float $pitch,
        public float $yaw,
    ) {
    }
}
