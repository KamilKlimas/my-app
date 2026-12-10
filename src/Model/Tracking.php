<?php

declare(strict_types=1);

namespace App\Model;

enum Tracking
{
    case Tracked;
    case NoSteamId;
    case NotInDemo;
}
