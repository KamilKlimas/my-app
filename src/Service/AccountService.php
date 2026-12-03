<?php

declare(strict_types=1);

namespace App\Service;

use App\I18n\Locale;
use App\Model\InvalidSteamId;
use App\Model\SteamId;
use App\Repository\UserRepository;

final class AccountService
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function changeLocale(int $userId, Locale $locale): void
    {
        $this->users->updateLocale($userId, $locale);
    }

    /** @return string|null null when saved (empty input clears the ID), else an error code 'steam_<code>' */
    public function changeSteamId(int $userId, string $input): ?string
    {
        try {
            $steamId = SteamId::fromOptionalInput($input);
        } catch (InvalidSteamId $error) {
            return 'steam_' . $error->errorCode;
        }

        $this->users->updateSteamId($userId, $steamId);

        return null;
    }
}
