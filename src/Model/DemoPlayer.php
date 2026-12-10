<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DemoPlayer
{
    public function __construct(
        public int $demoId,
        public SteamId $steamId,
        public string $name,
        public Side $finalSide,
        public int $scoreOwn,
        public int $scoreEnemy,
    ) {
    }
}
