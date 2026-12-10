<?php

declare(strict_types=1);

namespace App\Model;

enum SkipReason: string
{
    case TickGap = 'tick_gap';
    case PlayerMissing = 'player_missing';
}
