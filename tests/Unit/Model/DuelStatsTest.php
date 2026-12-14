<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\DiagnosisCode;
use App\Model\DuelStats;
use PHPUnit\Framework\TestCase;

final class DuelStatsTest extends TestCase
{
    public function testDuelsPerMatchIsRoundedToOneDecimal(): void
    {
        $this->assertSame(3.3, (new DuelStats(3, 3, 10, 0, []))->duelsPerMatch());
    }

    public function testDuelsPerMatchWithoutDemosIsZero(): void
    {
        $this->assertSame(0.0, (new DuelStats(0, 0, 0, 0, []))->duelsPerMatch());
    }

    public function testDuelsPerMatchCountsOnlyDemosWithTheTrackedPlayer(): void
    {
        $this->assertSame(8.5, (new DuelStats(5, 2, 17, 0, []))->duelsPerMatch());
    }

    public function testDuelsPerMatchWithoutTrackedDemosIsZero(): void
    {
        $this->assertSame(0.0, (new DuelStats(3, 0, 0, 0, []))->duelsPerMatch());
    }

    public function testTrainablePercentIsRoundedShareOfLostDuels(): void
    {
        $this->assertSame(67, (new DuelStats(1, 1, 3, 2, []))->trainablePercent());
    }

    public function testTrainablePercentWithoutLostDuelsIsZero(): void
    {
        $this->assertSame(0, (new DuelStats(1, 1, 0, 0, []))->trainablePercent());
    }

    public function testTopIssueShareIsCountedAgainstAllLostDuels(): void
    {
        $stats = new DuelStats(1, 1, 8, 4, ['crosshair_off' => 2, 'not_visible' => 4]);

        $this->assertSame(['code' => DiagnosisCode::NotVisible, 'share' => 50], $stats->topIssue());
    }

    public function testTopIssueTieKeepsTheFirstCodeGiven(): void
    {
        $stats = new DuelStats(1, 1, 4, 4, ['slow_reaction' => 2, 'moving_shot' => 2]);

        $this->assertSame(DiagnosisCode::SlowReaction, $stats->topIssue()['code'] ?? null);
    }

    public function testTopIssueWithoutDiagnosesIsNull(): void
    {
        $this->assertNull((new DuelStats(1, 1, 2, 2, []))->topIssue());
    }
}
