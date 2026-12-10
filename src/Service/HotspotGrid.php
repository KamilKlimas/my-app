<?php

declare(strict_types=1);

namespace App\Service;

final class HotspotGrid
{
    // Same literal in v_death_hotspots (migrations 011 and 012, D7); change both together.
    public const int CELL_SIZE = 256;

    public static function centre(int $cell): float
    {
        return ($cell + 0.5) * self::CELL_SIZE;
    }
}
