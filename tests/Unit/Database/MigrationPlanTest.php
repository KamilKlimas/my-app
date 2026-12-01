<?php

declare(strict_types=1);

namespace App\Tests\Unit\Database;

use App\Database\MigrationPlan;
use PHPUnit\Framework\TestCase;

final class MigrationPlanTest extends TestCase
{
    public function testEverythingIsPendingOnEmptyDatabase(): void
    {
        $pending = MigrationPlan::pending(['001_create_users.sql', '002_create_maps.sql'], []);

        $this->assertSame(['001_create_users.sql', '002_create_maps.sql'], $pending);
    }

    public function testNothingIsPendingWhenAllApplied(): void
    {
        $files = ['001_create_users.sql', '002_create_maps.sql'];

        $this->assertSame([], MigrationPlan::pending($files, $files));
    }

    public function testOnlyNewFilesArePending(): void
    {
        $pending = MigrationPlan::pending(
            ['001_create_users.sql', '002_create_maps.sql', '003_seed_maps.sql'],
            ['001_create_users.sql', '002_create_maps.sql'],
        );

        $this->assertSame(['003_seed_maps.sql'], $pending);
    }

    public function testPendingFilesAreSortedByName(): void
    {
        $pending = MigrationPlan::pending(['010_b.sql', '002_a.sql', '004_c.sql'], []);

        $this->assertSame(['002_a.sql', '004_c.sql', '010_b.sql'], $pending);
    }

    public function testFileOlderThanLastAppliedStillRuns(): void
    {
        $pending = MigrationPlan::pending(['001_a.sql', '002_b.sql', '003_c.sql'], ['001_a.sql', '003_c.sql']);

        $this->assertSame(['002_b.sql'], $pending);
    }

    public function testAppliedMigrationMissingOnDiskIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('001_gone.sql');

        MigrationPlan::pending(['002_b.sql'], ['001_gone.sql']);
    }

    public function testFileNameWithoutNumberPrefixIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MigrationPlan::pending(['create_users.sql'], []);
    }

    public function testFileNameWithTwoDigitPrefixIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MigrationPlan::pending(['01_create_users.sql'], []);
    }
}
