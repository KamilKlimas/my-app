<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\SteamId;
use PHPUnit\Framework\TestCase;

final class SteamIdRangeConsistencyTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testMigrationCheckUsesTheSameRangeAsSteamId(): void
    {
        $sql = $this->read('/database/migrations/006_create_demo_players.sql');

        $this->assertSame(2, preg_match_all('/steam_id BETWEEN (\d+) AND (\d+)/', $sql, $ranges, PREG_SET_ORDER));
        foreach ($ranges as [, $min, $max]) {
            $this->assertSame([(string) SteamId::MIN, (string) SteamId::MAX], [$min, $max]);
        }
    }

    public function testWorkerFiltersPlayersWithTheSameRangeAsSteamId(): void
    {
        $python = $this->read('/worker/duellab_worker/match.py');

        $this->assertSame(1, preg_match('/^STEAM_ID_MIN = (\d+)\r?$/m', $python, $min));
        $this->assertSame(1, preg_match('/^STEAM_ID_MAX = (\d+)\r?$/m', $python, $max));
        $this->assertSame([(string) SteamId::MIN, (string) SteamId::MAX], [$min[1], $max[1]]);
    }

    public function testRangeCoversExactlyTheThirtyTwoBitAccountNumbersOfIndividualAccounts(): void
    {
        $individualAccountBase = 0x0110000100000000;

        $this->assertSame([$individualAccountBase + 1, $individualAccountBase + 0xFFFFFFFF], [SteamId::MIN, SteamId::MAX]);
    }

    private function read(string $path): string
    {
        $contents = file_get_contents(self::ROOT . $path);
        $this->assertIsString($contents);

        return $contents;
    }
}
