<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Map;

final class PdoMapRepository implements MapRepository
{
    private const string SELECT = 'SELECT id, name, pos_x, pos_y, scale, radar_image_path, lower_level_max_z, lower_radar_image_path FROM maps';

    public function __construct(private readonly \PDO $database)
    {
    }

    public function findByName(string $name): ?Map
    {
        $statement = $this->database->prepare(self::SELECT . ' WHERE name = :name');
        $statement->execute(['name' => $name]);

        return $this->mapRow($statement->fetch());
    }

    public function findById(int $id): ?Map
    {
        $statement = $this->database->prepare(self::SELECT . ' WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $this->mapRow($statement->fetch());
    }

    /** @param array<string, mixed>|false $row */
    private function mapRow(array|false $row): ?Map
    {
        if ($row === false) {
            return null;
        }

        return new Map(
            (int) $row['id'],
            (string) $row['name'],
            (float) $row['pos_x'],
            (float) $row['pos_y'],
            (float) $row['scale'],
            $row['radar_image_path'] === null ? null : (string) $row['radar_image_path'],
            $row['lower_level_max_z'] === null ? null : (float) $row['lower_level_max_z'],
            $row['lower_radar_image_path'] === null ? null : (string) $row['lower_radar_image_path'],
        );
    }
}
