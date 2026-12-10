<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\RadarProjection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RadarProjectionTest extends TestCase
{
    private RadarProjection $mirage;

    protected function setUp(): void
    {
        $this->mirage = new RadarProjection(-3230.0, 1713.0, 5.0);
    }

    public static function nonPositiveScales(): array
    {
        return [
            'zero' => [0.0],
            'negative' => [-5.0],
        ];
    }

    public static function nonFiniteCalibrations(): array
    {
        return [
            'pos x not a number' => [NAN, 1713.0, 5.0],
            'pos y infinite' => [-3230.0, INF, 5.0],
            'scale not a number' => [-3230.0, 1713.0, NAN],
            'scale infinite' => [-3230.0, 1713.0, INF],
        ];
    }

    public function testOriginOfTheImageProjectsToTopLeftCorner(): void
    {
        $this->assertSame(['x' => 0.0, 'y' => 0.0], $this->mirage->project(-3230.0, 1713.0));
    }

    public function testPointOneImageWidthToTheRightProjectsToRightEdge(): void
    {
        $this->assertSame(1.0, $this->mirage->project(-3230.0 + 1024 * 5.0, 1713.0)['x']);
    }

    public function testPointOneImageHeightLowerInTheWorldProjectsToBottomEdge(): void
    {
        $this->assertSame(1.0, $this->mirage->project(-3230.0, 1713.0 - 1024 * 5.0)['y']);
    }

    public function testNegativeWorldCoordinatesProjectInsideTheImage(): void
    {
        $this->assertSame(['x' => 0.5, 'y' => 0.5], $this->mirage->project(-670.0, -847.0));
    }

    public function testPointOutsideTheImageIsReturnedUnclamped(): void
    {
        $point = $this->mirage->project(-3230.0 - 512.0, 1713.0 - 5632.0);

        $this->assertEqualsWithDelta(-0.1, $point['x'], 1e-12);
        $this->assertEqualsWithDelta(1.1, $point['y'], 1e-12);
    }

    #[DataProvider('nonPositiveScales')]
    public function testNonPositiveScaleIsRejected(float $scale): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RadarProjection(-3230.0, 1713.0, $scale);
    }

    #[DataProvider('nonFiniteCalibrations')]
    public function testNonFiniteCalibrationIsRejected(float $posX, float $posY, float $scale): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RadarProjection($posX, $posY, $scale);
    }
}
