<?php

declare(strict_types=1);

namespace App\Repository;

final class PdoPatternRepository implements PatternRepository
{
    public function __construct(private readonly \PDO $database)
    {
    }

    public function repeatsForDemo(int $userId, int $demoId): array
    {
        $statement = $this->database->prepare(
            'WITH mine AS (SELECT h.duel_id, h.user_id, h.map_id, h.cell_x, h.cell_y, h.level, h.primary_code, h.uploaded_at'
            . ' FROM v_death_hotspots h JOIN v_tracked_duels t ON t.id = h.duel_id'
            . ' WHERE h.user_id = :user_id AND t.demo_id = :demo_id AND h.primary_code IS NOT NULL)'
            . ' SELECT m.duel_id, COUNT(*) AS repeats'
            . ' FROM mine m JOIN v_death_hotspots o'
            . ' ON o.user_id = m.user_id AND o.map_id = m.map_id AND o.cell_x = m.cell_x AND o.cell_y = m.cell_y'
            . ' AND o.level = m.level AND o.primary_code = m.primary_code'
            . ' AND o.uploaded_at BETWEEN m.uploaded_at - make_interval(days => CAST(:days AS int)) AND m.uploaded_at'
            . ' GROUP BY m.duel_id',
        );
        $statement->execute(['user_id' => $userId, 'demo_id' => $demoId, 'days' => self::WINDOW_DAYS]);

        $repeats = [];
        foreach ($statement->fetchAll() as $row) {
            $repeats[(int) $row['duel_id']] = (int) $row['repeats'];
        }

        return $repeats;
    }
}
