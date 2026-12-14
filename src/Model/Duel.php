<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Duel
{
    /** @param list<DuelDiagnosis> $diagnoses */
    public function __construct(
        public int $id,
        public int $demoId,
        public int $roundNumber,
        public SteamId $victimSteamId,
        public SteamId $killerSteamId,
        public Side $victimSide,
        public int $deathTick,
        public ?DuelContact $contact,
        public Position $killerPosition,
        public Position $deathPosition,
        public int $deathLevel,
        public string $victimWeapon,
        public string $killerWeapon,
        public ?float $speedAtShot,
        public ?int $timeToDamageMs,
        public bool $flashed,
        public int $enemiesInvolved,
        public bool $trainable,
        public array $diagnoses,
    ) {
    }
}
