<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\DiagnosisCode;
use App\Model\Hotspot;
use App\Model\Side;

final class PdoHotspotRepository implements HotspotRepository
{
    public function __construct(private readonly \PDO $database)
    {
    }

    public function findSpots(int $userId, int $mapId, ?int $days, ?DiagnosisCode $issue, ?Side $side): array
    {
        [$where, $parameters] = $this->where($userId, $mapId, $days, $issue, $side);

        // mode() skips NULL codes; on a tie it takes the first value in its ORDER BY.
        $statement = $this->database->prepare(
            'WITH deaths AS (SELECT cell_x, cell_y, level, trainable, primary_code FROM v_death_hotspots WHERE ' . $where . '),'
            . ' spots AS (SELECT cell_x, cell_y, level, COUNT(*) AS deaths, COUNT(*) FILTER (WHERE trainable) AS trainable_deaths,'
            . ' mode() WITHIN GROUP (ORDER BY primary_code) AS main_issue'
            . ' FROM deaths GROUP BY cell_x, cell_y, level)'
            . ' SELECT s.cell_x, s.cell_y, s.level, s.deaths, s.trainable_deaths, s.main_issue,'
            . ' (SELECT COUNT(*) FROM deaths d WHERE d.cell_x = s.cell_x AND d.cell_y = s.cell_y AND d.level = s.level'
            . ' AND d.primary_code = s.main_issue) AS main_issue_deaths'
            . ' FROM spots s ORDER BY s.deaths DESC, s.cell_x, s.cell_y, s.level',
        );
        $statement->execute($parameters);

        return array_map($this->mapRow(...), $statement->fetchAll());
    }

    public function causeCounts(int $userId, int $mapId, ?int $days, ?Side $side): array
    {
        [$where, $parameters] = $this->where($userId, $mapId, $days, null, $side);

        $statement = $this->database->prepare(
            'SELECT primary_code, COUNT(*) AS deaths FROM v_death_hotspots WHERE ' . $where
            . ' GROUP BY primary_code ORDER BY deaths DESC, primary_code',
        );
        $statement->execute($parameters);

        return array_map(
            static fn (array $row): array => [
                'code' => $row['primary_code'] === null ? null : (string) $row['primary_code'],
                'deaths' => (int) $row['deaths'],
            ],
            $statement->fetchAll(),
        );
    }

    public function firstMapWithDeaths(int $userId): ?string
    {
        $statement = $this->database->prepare(
            'SELECT m.name FROM v_death_hotspots h JOIN maps m ON m.id = h.map_id'
            . ' WHERE h.user_id = :user_id ORDER BY m.name LIMIT 1',
        );
        $statement->execute(['user_id' => $userId]);
        $name = $statement->fetchColumn();

        return $name === false ? null : (string) $name;
    }

    /** @return array{string, array<string, int|string>} SQL fragments are fixed here; values only travel as parameters */
    private function where(int $userId, int $mapId, ?int $days, ?DiagnosisCode $issue, ?Side $side): array
    {
        $conditions = ['user_id = :user_id', 'map_id = :map_id'];
        $parameters = ['user_id' => $userId, 'map_id' => $mapId];

        if ($days !== null) {
            $conditions[] = 'uploaded_at >= now() - make_interval(days => CAST(:days AS int))';
            $parameters['days'] = $days;
        }
        if ($issue !== null) {
            $conditions[] = 'primary_code = :issue';
            $parameters['issue'] = $issue->value;
        }
        if ($side !== null) {
            $conditions[] = 'side = :side';
            $parameters['side'] = $side->value;
        }

        return [implode(' AND ', $conditions), $parameters];
    }

    /** @param array<string, mixed> $row */
    private function mapRow(array $row): Hotspot
    {
        return new Hotspot(
            (int) $row['cell_x'],
            (int) $row['cell_y'],
            (int) $row['level'],
            (int) $row['deaths'],
            (int) $row['trainable_deaths'],
            $row['main_issue'] === null ? null : DiagnosisCode::from((string) $row['main_issue']),
            (int) $row['main_issue_deaths'],
        );
    }
}
