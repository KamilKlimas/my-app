<?php

declare(strict_types=1);

namespace App\Model;

final readonly class SteamId
{
    // The SteamID64 range of individual accounts; the same bounds are the CHECK on users.steam_id (migration 006).
    public const MIN = 76561197960265729;
    public const MAX = 76561202255233023;

    // Anchored at the start and closed by "/" after the host, so evil.example/profiles/…,
    // steamcommunity.com.evil.example/… and steamcommunity.com@evil.example/… never match.
    private const PROFILE_LINK = '~^(?:https?://)?(?:www\.)?steamcommunity\.com/(profiles|id)/([^/?#]+)/?(?:[?#].*)?$~i';

    private function __construct(public string $value)
    {
    }

    public static function fromInput(string $input): self
    {
        $input = trim($input);

        if (preg_match(self::PROFILE_LINK, $input, $match) === 1) {
            return self::fromLink(strtolower($match[1]), $match[2]);
        }

        if (str_contains($input, '/') || str_contains($input, '.')) {
            throw new InvalidSteamId(InvalidSteamId::NOT_A_STEAM_LINK);
        }

        return self::fromDigits($input);
    }

    // Empty means "no Steam ID": the field is optional at registration and clearing it removes the ID.
    public static function fromOptionalInput(string $input): ?self
    {
        return trim($input) === '' ? null : self::fromInput($input);
    }

    private static function fromLink(string $kind, string $segment): self
    {
        // /id/<name> is a vanity name; turning it into a number needs the Steam Web API (D2).
        if ($kind === 'id') {
            throw new InvalidSteamId(InvalidSteamId::VANITY_URL);
        }

        return self::fromDigits($segment);
    }

    private static function fromDigits(string $digits): self
    {
        if (!ctype_digit($digits)) {
            throw new InvalidSteamId(InvalidSteamId::NOT_NUMERIC);
        }

        // Length first: a longer digit string would overflow int in the comparison below.
        if (strlen($digits) !== 17 || (int) $digits < self::MIN || (int) $digits > self::MAX) {
            throw new InvalidSteamId(InvalidSteamId::OUT_OF_RANGE);
        }

        return new self($digits);
    }
}
