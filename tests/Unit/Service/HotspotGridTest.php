<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HotspotGrid;
use PHPUnit\Framework\TestCase;

final class HotspotGridTest extends TestCase
{
    public function testCentreOfCellZeroIsHalfACell(): void
    {
        $this->assertSame(128.0, HotspotGrid::centre(0));
    }

    public function testCentreOfNegativeCellLiesInsideThatCell(): void
    {
        $this->assertSame(-640.0, HotspotGrid::centre(-3));
    }
}
