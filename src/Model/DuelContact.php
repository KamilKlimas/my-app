<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DuelContact
{
    public function __construct(
        public int $firstContactTick,
        public Position $contact,
        public ViewAngle $contactView,
        public Position $spawn,
        public ViewAngle $spawnView,
        public float $crosshairOffsetDeg,
    ) {
    }
}
