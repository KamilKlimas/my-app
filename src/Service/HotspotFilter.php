<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\Query;
use App\Model\DiagnosisCode;
use App\Model\Side;

final readonly class HotspotFilter
{
    public const array PERIODS = ['7', '30', '90'];

    public const string ALL = 'all';

    public const string BOTH_SIDES = 'both';

    public const array SIDES = ['ct' => Side::CounterTerrorist, 't' => Side::Terrorist];

    public function __construct(
        public ?string $map,
        public ?int $days,
        public ?DiagnosisCode $issue,
        public ?Side $side,
    ) {
    }

    /**
     * An unknown value falls back to its default: the preferred map when owned, else the first owned map; all time, every issue, both sides.
     *
     * @param list<string> $ownedMaps
     */
    public static function fromQuery(Query $query, array $ownedMaps, ?string $preferredMap = null): self
    {
        $map = $query->string('map', '');
        $days = $query->string('days', self::ALL);
        $defaultMap = in_array($preferredMap, $ownedMaps, true) ? $preferredMap : ($ownedMaps[0] ?? null);

        return new self(
            in_array($map, $ownedMaps, true) ? $map : $defaultMap,
            in_array($days, self::PERIODS, true) ? (int) $days : null,
            DiagnosisCode::tryFrom($query->string('issue', self::ALL)),
            self::SIDES[$query->string('side', self::BOTH_SIDES)] ?? null,
        );
    }

    /**
     * The query parameters that select this filter again; the map is '' when the user has none.
     *
     * @return array{map: string, days: string, issue: string, side: string}
     */
    public function queryValues(): array
    {
        return [
            'map' => $this->map ?? '',
            'days' => $this->days === null ? self::ALL : (string) $this->days,
            'issue' => $this->issue === null ? self::ALL : $this->issue->value,
            'side' => $this->side === null ? self::BOTH_SIDES : (string) array_search($this->side, self::SIDES, true),
        ];
    }
}
