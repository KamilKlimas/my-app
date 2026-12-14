<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DuelRadar
{
    /** @param list<RoundDeath> $otherDeaths every other death of the same round, all players */
    public function __construct(
        public int $duelId,
        public int $mapId,
        public bool $trainable,
        public ?RadarPoint $contact,
        public ?float $contactYaw,
        public RadarPoint $killer,
        public RadarPoint $death,
        public array $otherDeaths,
    ) {
    }
}
