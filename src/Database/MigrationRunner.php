<?php

declare(strict_types=1);

namespace App\Database;

final class MigrationRunner
{
    private const LOCK_KEY = 7243001;

    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $migrationsDir,
        private readonly ?string $demoSeedFile,
    ) {
    }

    /** @return list<string> names of the migrations applied by this run */
    public function run(): array
    {
        $this->pdo->exec('SELECT pg_advisory_lock(' . self::LOCK_KEY . ')');

        try {
            $this->ensureTable();
            $applied = [];

            foreach (MigrationPlan::pending($this->availableFiles(), $this->appliedNames()) as $name) {
                $this->apply($name);
                $applied[] = $name;
            }

            if ($this->demoSeedFile !== null) {
                $this->pdo->exec($this->read($this->demoSeedFile));
            }

            return $applied;
        } finally {
            $this->unlock();
        }
    }

    private function unlock(): void
    {
        try {
            $this->pdo->exec('SELECT pg_advisory_unlock(' . self::LOCK_KEY . ')');
        } catch (\PDOException) {
        }
    }

    private function ensureTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . 'name VARCHAR(255) PRIMARY KEY, applied_at TIMESTAMPTZ NOT NULL DEFAULT now())'
        );
    }

    /** @return list<string> */
    private function availableFiles(): array
    {
        $files = glob($this->migrationsDir . '/*.sql');

        return array_map('basename', $files === false ? [] : $files);
    }

    /** @return list<string> */
    private function appliedNames(): array
    {
        return $this->pdo->query('SELECT name FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function apply(string $name): void
    {
        $sql = $this->read($this->migrationsDir . '/' . $name);

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec($sql);
            $this->pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }
    }

    private function read(string $path): string
    {
        $sql = file_get_contents($path);

        if ($sql === false) {
            throw new \RuntimeException('Cannot read ' . $path);
        }

        return $sql;
    }
}
