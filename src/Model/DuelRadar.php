<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DuelRadar
{
    /** @param list<RoundDeath> $otherDeaths the other stored lost duels of the same round, all players (no teamkills, suicides or skipped deaths) */
    public function __construct(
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
