<?php

declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Database\DatabaseConfig;
use App\Database\MigrationRunner;
use App\Environment;

require __DIR__ . '/../vendor/autoload.php';

try {
    $environment = Environment::fromEnvironment(getenv());
    $pdo = (new ConnectionFactory())->create(DatabaseConfig::fromEnvironment(getenv()));
    $root = dirname(__DIR__);
    $seed = $environment->loadsDemoAccounts() ? $root . '/database/seeds/demo_accounts.sql' : null;

    $applied = (new MigrationRunner($pdo, $root . '/database/migrations', $seed))->run();
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

echo $applied === []
    ? 'Database is up to date.' . PHP_EOL
    : 'Applied: ' . implode(', ', $applied) . PHP_EOL;
