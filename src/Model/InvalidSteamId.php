<?php

declare(strict_types=1);

namespace App\Model;

// Carries a code, not text: the form translates it as register.error.steam_<code> (T5b).
final class InvalidSteamId extends \InvalidArgumentException
{
    public const NOT_NUMERIC = 'not_numeric';
    public const OUT_OF_RANGE = 'out_of_range';
    public const VANITY_URL = 'vanity_url';
    public const NOT_A_STEAM_LINK = 'not_a_steam_link';

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct('Invalid Steam ID: ' . $errorCode);
    }
}
