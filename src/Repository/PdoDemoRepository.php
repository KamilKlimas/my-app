<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Demo;
use App\Model\DemoStatus;
use App\Model\SteamId;

final class PdoDemoRepository implements DemoRepository
{
    private const string SELECT = 'SELECT d.id, d.user_id, m.name AS map_name, d.file_path, d.status, d.progress,'
        . ' d.error_code, d.played_at, d.uploaded_at, d.processed_at, d.tracked_steam_id, d.rounds_played'
        . ' FROM demos d LEFT JOIN maps m ON m.id = d.map_id';

    public function __construct(private readonly \PDO $database)
    {
    }

    public function findForUser(int $userId, ?string $mapName): array
    {
        $sql = self::SELECT . ' WHERE d.user_id = :user_id';
        $parameters = ['user_id' => $userId];

        if ($mapName !== null) {
            $sql .= ' AND m.name = :map_name';
            $parameters['map_name'] = $mapName;
        }

        $statement = $this->database->prepare($sql . ' ORDER BY d.uploaded_at DESC, d.id DESC');
        $statement->execute($parameters);

        return array_map($this->mapRow(...), $statement->fetchAll());
    }

    public function findOwned(int $userId, int $demoId): ?Demo
    {
        $statement = $this->database->prepare(self::SELECT . ' WHERE d.id = :id AND d.user_id = :user_id');
        $statement->execute(['id' => $demoId, 'user_id' => $userId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->mapRow($row);
    }

    public function countForUser(int $userId): int
    {
        $statement = $this->database->prepare('SELECT COUNT(*) FROM demos WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    public function countActiveForUser(int $userId): int
    {
        $statement = $this->database->prepare(
            "SELECT COUNT(*) FROM demos WHERE user_id = :user_id AND status IN ('pending', 'processing')",
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    public function create(int $userId, string $filePath): int
    {
        $statement = $this->database->prepare(
            'INSERT INTO demos (user_id, file_path) VALUES (:user_id, :file_path) RETURNING id',
        );
        $statement->execute(['user_id' => $userId, 'file_path' => $filePath]);

        return (int) $statement->fetchColumn();
    }

    public function mapNamesForUser(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT DISTINCT m.name FROM demos d JOIN maps m ON m.id = d.map_id'
            . ' WHERE d.user_id = :user_id ORDER BY m.name',
        );
        $statement->execute(['user_id' => $userId]);

        return array_map(strval(...), $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @param array<string, mixed> $row */
    private function mapRow(array $row): Demo
    {
        return new Demo(
            (int) $row['id'],
            (int) $row['user_id'],
            $row['map_name'] === null ? null : (string) $row['map_name'],
            (string) $row['file_path'],
            DemoStatus::from((string) $row['status']),
            (int) $row['progress'],
            $row['error_code'] === null ? null : (string) $row['error_code'],
            $this->time($row['played_at']),
            new \DateTimeImmutable((string) $row['uploaded_at']),
            $this->time($row['processed_at']),
            $row['tracked_steam_id'] === null ? null : SteamId::fromInput((string) $row['tracked_steam_id']),
            $row['rounds_played'] === null ? null : (int) $row['rounds_played'],
        );
    }

    private function time(mixed $value): ?\DateTimeImmutable
    {
        return $value === null ? null : new \DateTimeImmutable((string) $value);
    }
}
