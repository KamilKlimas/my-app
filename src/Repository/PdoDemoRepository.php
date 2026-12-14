<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Demo;
use App\Model\DemoPlayer;
use App\Model\DemoStatus;
use App\Model\Outcome;
use App\Model\Side;
use App\Model\SteamId;
use App\Model\Tracking;

final class PdoDemoRepository implements DemoRepository
{
    private const string SELECT = 'SELECT d.id, d.user_id, m.name AS map_name, d.file_path, d.status, d.progress,'
        . ' d.error_code, d.played_at, d.uploaded_at, d.processed_at, d.tracked_steam_id, d.rounds_played,'
        . ' d.duration_seconds'
        . ' FROM demos d LEFT JOIN maps m ON m.id = d.map_id';

    private const string TRACKED_PLAYER = 'SELECT p.demo_id, p.steam_id, p.name, p.team_number, p.score_own, p.score_enemy'
        . ' FROM v_tracked_players t JOIN demo_players p ON p.demo_id = t.demo_id AND p.steam_id = t.steam_id';

    public function __construct(private readonly \PDO $database)
    {
    }

    public function findForUser(int $userId, ?string $mapName, ?Outcome $outcome): array
    {
        $sql = self::SELECT . ' WHERE d.user_id = :user_id';
        $parameters = ['user_id' => $userId];

        if ($mapName !== null) {
            $sql .= ' AND m.name = :map_name';
            $parameters['map_name'] = $mapName;
        }

        if ($outcome !== null) {
            $sql .= ' AND EXISTS (' . self::TRACKED_PLAYER . ' WHERE t.demo_id = d.id AND ' . $this->outcomeCondition($outcome) . ')';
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

    public function countReadyForUser(int $userId): int
    {
        $statement = $this->database->prepare("SELECT COUNT(*) FROM demos WHERE user_id = :user_id AND status = 'ready'");
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    public function countTrackedForUser(int $userId): int
    {
        $statement = $this->database->prepare('SELECT COUNT(*) FROM v_tracked_players WHERE user_id = :user_id AND in_demo');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    public function playersFor(int $userId, int $demoId): array
    {
        $statement = $this->database->prepare(
            'SELECT p.demo_id, p.steam_id, p.name, p.team_number, p.score_own, p.score_enemy'
            . ' FROM demo_players p JOIN demos d ON d.id = p.demo_id'
            . ' WHERE d.id = :demo_id AND d.user_id = :user_id ORDER BY p.team_number, p.name, p.steam_id',
        );
        $statement->execute(['demo_id' => $demoId, 'user_id' => $userId]);

        return array_map($this->mapPlayer(...), $statement->fetchAll());
    }

    public function trackedPlayerFor(int $userId, int $demoId): ?DemoPlayer
    {
        $statement = $this->database->prepare(self::TRACKED_PLAYER . ' WHERE t.demo_id = :demo_id AND t.user_id = :user_id');
        $statement->execute(['demo_id' => $demoId, 'user_id' => $userId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->mapPlayer($row);
    }

    public function trackedPlayersForUser(int $userId): array
    {
        $statement = $this->database->prepare(self::TRACKED_PLAYER . ' WHERE t.user_id = :user_id');
        $statement->execute(['user_id' => $userId]);
        $players = [];

        foreach ($statement->fetchAll() as $row) {
            $player = $this->mapPlayer($row);
            $players[$player->demoId] = $player;
        }

        return $players;
    }

    public function trackingFor(int $userId, int $demoId): ?Tracking
    {
        $statement = $this->database->prepare(
            'SELECT steam_id, in_demo FROM v_tracked_players WHERE demo_id = :demo_id AND user_id = :user_id',
        );
        $statement->execute(['demo_id' => $demoId, 'user_id' => $userId]);
        $row = $statement->fetch();

        return match (true) {
            $row === false => null,
            $row['steam_id'] === null => Tracking::NoSteamId,
            $row['in_demo'] === true => Tracking::Tracked,
            default => Tracking::NotInDemo,
        };
    }

    public function setTrackedPlayer(int $userId, int $demoId, SteamId $steamId): bool
    {
        $statement = $this->database->prepare(
            "UPDATE demos SET tracked_steam_id = :steam_id WHERE id = :demo_id AND user_id = :user_id AND status = 'ready'"
            . ' AND EXISTS (SELECT 1 FROM demo_players p WHERE p.demo_id = :player_demo_id AND p.steam_id = :player_steam_id)',
        );
        $statement->execute([
            'steam_id' => $steamId->value,
            'demo_id' => $demoId,
            'user_id' => $userId,
            'player_demo_id' => $demoId,
            'player_steam_id' => $steamId->value,
        ]);

        return $statement->rowCount() === 1;
    }

    // A draw is neither a win nor a loss.
    private function outcomeCondition(Outcome $outcome): string
    {
        return match ($outcome) {
            Outcome::Win => 'p.score_own > p.score_enemy',
            Outcome::Loss => 'p.score_own < p.score_enemy',
        };
    }

    /** @param array<string, mixed> $row */
    private function mapPlayer(array $row): DemoPlayer
    {
        return new DemoPlayer(
            (int) $row['demo_id'],
            SteamId::fromInput((string) $row['steam_id']),
            (string) $row['name'],
            // team_number is the game's own: 2 = T, 3 = CT (CHECK in migration 006).
            (int) $row['team_number'] === 2 ? Side::Terrorist : Side::CounterTerrorist,
            (int) $row['score_own'],
            (int) $row['score_enemy'],
        );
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
            $row['duration_seconds'] === null ? null : (int) $row['duration_seconds'],
        );
    }

    private function time(mixed $value): ?\DateTimeImmutable
    {
        return $value === null ? null : new \DateTimeImmutable((string) $value);
    }
}
