<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Map;

final class PdoMapRepository implements MapRepository
{
    public function __construct(private readonly \PDO $database)
    {
    }

    public function findByName(string $name): ?Map
    {
        $statement = $this->database->prepare(
            'SELECT id, name, pos_x, pos_y, scale, radar_image_path, lower_level_max_z, lower_radar_image_path'
            . ' FROM maps WHERE name = :name',
        );
        $statement->execute(['name' => $name]);
        $row = $statement->fetch();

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
