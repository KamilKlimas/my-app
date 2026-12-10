<?php

declare(strict_types=1);

namespace App\Model;

enum DiagnosisCode: string
{
    case CrosshairOff = 'crosshair_off';
    case MovingShot = 'moving_shot';
    case SlowReaction = 'slow_reaction';
    case Flashed = 'flashed';
    case NotVisible = 'not_visible';
    case Crossfire = 'crossfire';
}
