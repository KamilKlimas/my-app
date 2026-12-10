<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\Query;
use App\Model\DiagnosisCode;
use App\Model\Side;

final readonly class HotspotFilter
{
    public const array PERIODS = ['7', '30', '90'];

    private const array SIDES = ['ct' => Side::CounterTerrorist, 't' => Side::Terrorist];

    public function __construct(
        public ?string $map,
        public ?int $days,
        public ?DiagnosisCode $issue,
        public ?Side $side,
    ) {
    }

    /**
     * An unknown value falls back to its default: the first owned map, all time, every issue, both sides.
     *
     * @param list<string> $ownedMaps
     */
    public static function fromQuery(Query $query, array $ownedMaps): self
    {
        $map = $query->string('map', '');
        $days = $query->string('days', 'all');

        return new self(
            in_array($map, $ownedMaps, true) ? $map : ($ownedMaps[0] ?? null),
            in_array($days, self::PERIODS, true) ? (int) $days : null,
            DiagnosisCode::tryFrom($query->string('issue', 'all')),
            self::SIDES[$query->string('side', 'both')] ?? null,
        );
    }
}
