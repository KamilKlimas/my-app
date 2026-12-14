<?php

declare(strict_types=1);

namespace App\Model;

enum Outcome: string
{
    case Win = 'win';
    case Loss = 'loss';
}
