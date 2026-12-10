<?php

declare(strict_types=1);

namespace App\Model;

enum Side: string
{
    case CounterTerrorist = 'CT';
    case Terrorist = 'T';
}
