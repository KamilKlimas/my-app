<?php

declare(strict_types=1);

namespace App\Model;

final readonly class RoundDeath
{
    public function __construct(
        public Side $victimSide,
        public RadarPoint $death,
    ) {
    }
}
