<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\DiagnosisCode;
use App\Model\Duel;
use App\Model\DuelContact;
use App\Model\DuelDiagnosis;
use App\Model\DuelRadar;
use App\Model\Position;
use App\Model\RadarPoint;
use App\Model\RoundDeath;
use App\Model\Side;
use App\Model\SkippedDuel;
use App\Model\SkipReason;
use App\Model\SteamId;
use App\Model\ViewAngle;

final class PdoDuelRepository implements DuelRepository
{
    // One row per (duel, diagnosis); a duel without diagnoses still comes once, with NULL diagnosis columns.
    private const string SELECT = 'SELECT t.id, t.demo_id, t.round_number, t.victim_steam_id, t.killer_steam_id, t.victim_side,'
        . ' t.first_contact_tick, t.death_tick, t.contact_x, t.contact_y, t.contact_z, t.contact_pitch, t.contact_yaw,'
        . ' t.spawn_x, t.spawn_y, t.spawn_z, t.spawn_pitch, t.spawn_yaw, t.killer_x, t.killer_y, t.killer_z,'
        . ' t.death_x, t.death_y, t.death_z, map_level(t.death_z, m.lower_level_max_z) AS death_level, t.victim_weapon, t.killer_weapon, t.crosshair_offset_deg,'
        . ' t.speed_at_shot, t.time_to_damage_ms, t.flashed, t.enemies_involved, t.trainable,'
        . ' c.code, x.measured_value, c.threshold, c.unit, c.severity, c.trainable AS code_trainable'
        . ' FROM v_tracked_duels t'
        . ' JOIN maps m ON m.id = t.map_id'
        . ' LEFT JOIN duel_diagnoses x ON x.duel_id = t.id'
        . ' LEFT JOIN diagnosis_types c ON c.id = x.diagnosis_type_id';

    private const string ORDER = ' ORDER BY t.round_number, t.death_tick, t.id, c.severity DESC';

    public function __construct(private readonly \PDO $database)
    {
    }

    public function findForDemo(int $userId, int $demoId): array
    {
        $statement = $this->database->prepare(self::SELECT . ' WHERE t.user_id = :user_id AND t.demo_id = :demo_id' . self::ORDER);
        $statement->execute(['user_id' => $userId, 'demo_id' => $demoId]);

        return $this->mapRows($statement->fetchAll());
    }

    public function findOwned(int $userId, int $duelId): ?Duel
    {
        $statement = $this->database->prepare(self::SELECT . ' WHERE t.user_id = :user_id AND t.id = :id' . self::ORDER);
        $statement->execute(['user_id' => $userId, 'id' => $duelId]);

        return $this->mapRows($statement->fetchAll())[0] ?? null;
    }

    public function findRadar(int $userId, int $duelId): ?DuelRadar
    {
        $statement = $this->database->prepare(
            'SELECT t.id, t.map_id, t.trainable, t.contact_x, t.contact_y, t.contact_yaw,'
            . ' map_level(t.contact_z, m.lower_level_max_z) AS contact_level,'
            . ' t.killer_x, t.killer_y, map_level(t.killer_z, m.lower_level_max_z) AS killer_level,'
            . ' t.death_x, t.death_y, map_level(t.death_z, m.lower_level_max_z) AS death_level'
            . ' FROM v_tracked_duels t JOIN maps m ON m.id = t.map_id'
            . ' WHERE t.user_id = :user_id AND t.id = :id',
        );
        $statement->execute(['user_id' => $userId, 'id' => $duelId]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return new DuelRadar(
            (int) $row['id'],
            (int) $row['map_id'],
            (bool) $row['trainable'],
            $row['contact_x'] === null ? null : $this->radarPoint($row, 'contact'),
            $this->nullableFloat($row['contact_yaw']),
            $this->radarPoint($row, 'killer'),
            $this->radarPoint($row, 'death'),
            $this->otherDeaths($userId, $duelId),
        );
    }

    public function skippedForDemo(int $userId, int $demoId): array
    {
        $statement = $this->database->prepare(
            'SELECT s.round_number, s.death_tick, s.reason, s.missing_tick,'
            . ' COALESCE(s.victim_steam_id = tp.steam_id, false) AS tracked'
            . ' FROM skipped_duels s'
            . ' JOIN v_tracked_players tp ON tp.demo_id = s.demo_id'
            . ' WHERE tp.user_id = :user_id AND s.demo_id = :demo_id'
            . ' ORDER BY s.round_number, s.death_tick',
        );
        $statement->execute(['user_id' => $userId, 'demo_id' => $demoId]);

        return array_map(
            static fn (array $row): SkippedDuel => new SkippedDuel(
                (int) $row['round_number'],
                (int) $row['death_tick'],
                SkipReason::from((string) $row['reason']),
                (int) $row['missing_tick'],
                (bool) $row['tracked'],
            ),
            $statement->fetchAll(),
        );
    }

    public function lostCountsForUser(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT demo_id, COUNT(*) FROM v_tracked_duels WHERE user_id = :user_id GROUP BY demo_id',
        );
        $statement->execute(['user_id' => $userId]);

        return array_map(intval(...), $statement->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    public function primaryCountsForUser(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT primary_code, COUNT(*) AS lost, COUNT(*) FILTER (WHERE trainable) AS trainable'
            . ' FROM v_death_hotspots WHERE user_id = :user_id'
            . ' GROUP BY primary_code ORDER BY lost DESC, primary_code',
        );
        $statement->execute(['user_id' => $userId]);

        return array_map(
            static fn (array $row): array => [
                'code' => $row['primary_code'] === null ? null : (string) $row['primary_code'],
                'lost' => (int) $row['lost'],
                'trainable' => (int) $row['trainable'],
            ],
            $statement->fetchAll(),
        );
    }

    /**
     * @param list<array<string, mixed>> $rows ordered by duel
     * @return list<Duel>
     */
    private function mapRows(array $rows): array
    {
        $byDuel = [];

        foreach ($rows as $row) {
            $byDuel[(int) $row['id']][] = $row;
        }

        return array_values(array_map($this->mapDuel(...), $byDuel));
    }

    /** @param non-empty-list<array<string, mixed>> $rows the same duel, one row per diagnosis */
    private function mapDuel(array $rows): Duel
    {
        $row = $rows[0];

        return new Duel(
            (int) $row['id'],
            (int) $row['demo_id'],
            (int) $row['round_number'],
            SteamId::fromInput((string) $row['victim_steam_id']),
            SteamId::fromInput((string) $row['killer_steam_id']),
            Side::from((string) $row['victim_side']),
            (int) $row['death_tick'],
            $this->contact($row),
            $this->position($row, 'killer'),
            $this->position($row, 'death'),
            (int) $row['death_level'],
            (string) $row['victim_weapon'],
            (string) $row['killer_weapon'],
            $this->nullableFloat($row['speed_at_shot']),
            $row['time_to_damage_ms'] === null ? null : (int) $row['time_to_damage_ms'],
            (bool) $row['flashed'],
            (int) $row['enemies_involved'],
            (bool) $row['trainable'],
            $this->diagnoses($rows),
        );
    }

    /** @param array<string, mixed> $row */
    private function contact(array $row): ?DuelContact
    {
        // The table's CHECK keeps the contact columns all NULL or all set, so one column decides.
        if ($row['first_contact_tick'] === null) {
            return null;
        }

        return new DuelContact(
            (int) $row['first_contact_tick'],
            $this->position($row, 'contact'),
            new ViewAngle((float) $row['contact_pitch'], (float) $row['contact_yaw']),
            $this->position($row, 'spawn'),
            new ViewAngle((float) $row['spawn_pitch'], (float) $row['spawn_yaw']),
            (float) $row['crosshair_offset_deg'],
        );
    }

    /** @param array<string, mixed> $row */
    private function position(array $row, string $prefix): Position
    {
        return new Position((float) $row[$prefix . '_x'], (float) $row[$prefix . '_y'], (float) $row[$prefix . '_z']);
    }

    /**
     * @param non-empty-list<array<string, mixed>> $rows
     * @return list<DuelDiagnosis> highest severity first
     */
    private function diagnoses(array $rows): array
    {
        $diagnoses = [];

        foreach ($rows as $row) {
            if ($row['code'] === null) {
                continue;
            }

            $diagnoses[] = new DuelDiagnosis(
                DiagnosisCode::from((string) $row['code']),
                $this->nullableFloat($row['measured_value']),
                $this->nullableFloat($row['threshold']),
                $row['unit'] === null ? null : (string) $row['unit'],
                (int) $row['severity'],
                (bool) $row['code_trainable'],
            );
        }

        return $diagnoses;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /** @return list<RoundDeath> */
    private function otherDeaths(int $userId, int $duelId): array
    {
        $statement = $this->database->prepare(
            'SELECT o.victim_side, o.death_x, o.death_y, map_level(o.death_z, m.lower_level_max_z) AS death_level'
            . ' FROM v_tracked_duels t'
            . ' JOIN duels o ON o.demo_id = t.demo_id AND o.round_number = t.round_number AND o.id <> t.id'
            . ' JOIN maps m ON m.id = t.map_id'
            . ' WHERE t.user_id = :user_id AND t.id = :id'
            . ' ORDER BY o.death_tick, o.id',
        );
        $statement->execute(['user_id' => $userId, 'id' => $duelId]);

        return array_map(
            fn (array $row): RoundDeath => new RoundDeath(Side::from((string) $row['victim_side']), $this->radarPoint($row, 'death')),
            $statement->fetchAll(),
        );
    }

    /** @param array<string, mixed> $row */
    private function radarPoint(array $row, string $prefix): RadarPoint
    {
        return new RadarPoint((float) $row[$prefix . '_x'], (float) $row[$prefix . '_y'], (int) $row[$prefix . '_level']);
    }
}
