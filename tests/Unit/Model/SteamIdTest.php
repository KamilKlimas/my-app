<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\InvalidSteamId;
use App\Model\SteamId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SteamIdTest extends TestCase
{
    public static function acceptedInputs(): array
    {
        return [
            'bare id' => ['76561198000000001'],
            'bare id with whitespace' => ["  76561198000000001\n"],
            'lowest valid id' => ['76561197960265729'],
            'highest valid id' => ['76561202255233023'],
            'profile link' => ['https://steamcommunity.com/profiles/76561198000000001'],
            'profile link with slash' => ['https://steamcommunity.com/profiles/76561198000000001/'],
            'profile link with whitespace' => [' https://steamcommunity.com/profiles/76561198000000001/ '],
            'profile link over http' => ['http://steamcommunity.com/profiles/76561198000000001'],
            'profile link with www' => ['https://www.steamcommunity.com/profiles/76561198000000001'],
            'profile link without scheme' => ['steamcommunity.com/profiles/76561198000000001'],
            'profile link with query' => ['https://steamcommunity.com/profiles/76561198000000001/?l=polish'],
            'profile link in capitals' => ['HTTPS://SteamCommunity.com/profiles/76561198000000001'],
        ];
    }

    public static function rejectedInputs(): array
    {
        return [
            'empty' => ['', InvalidSteamId::NOT_NUMERIC],
            'only whitespace' => ['   ', InvalidSteamId::NOT_NUMERIC],
            'letters' => ['nightowl', InvalidSteamId::NOT_NUMERIC],
            'digits with a letter' => ['7656119800000000x', InvalidSteamId::NOT_NUMERIC],
            'negative number' => ['-76561198000000001', InvalidSteamId::NOT_NUMERIC],
            'sixteen digits' => ['7656119800000000', InvalidSteamId::OUT_OF_RANGE],
            'twenty digits' => ['76561198000000001000', InvalidSteamId::OUT_OF_RANGE],
            'just below range' => ['76561197960265728', InvalidSteamId::OUT_OF_RANGE],
            'just above range' => ['76561202255233024', InvalidSteamId::OUT_OF_RANGE],
            'profile link out of range' => ['https://steamcommunity.com/profiles/76561197960265728', InvalidSteamId::OUT_OF_RANGE],
            'profile link with name' => ['https://steamcommunity.com/profiles/nightowl', InvalidSteamId::NOT_NUMERIC],
            'vanity link' => ['https://steamcommunity.com/id/someone', InvalidSteamId::VANITY_URL],
            'vanity link with slash' => ['https://steamcommunity.com/id/someone/', InvalidSteamId::VANITY_URL],
            'other host' => ['https://evil.example/profiles/76561198000000001', InvalidSteamId::NOT_A_STEAM_LINK],
            'steam host as subdomain' => ['https://steamcommunity.com.evil.example/profiles/76561198000000001', InvalidSteamId::NOT_A_STEAM_LINK],
            'steam host as user info' => ['https://steamcommunity.com@evil.example/profiles/76561198000000001', InvalidSteamId::NOT_A_STEAM_LINK],
            'host with steam suffix' => ['https://notsteamcommunity.com/profiles/76561198000000001', InvalidSteamId::NOT_A_STEAM_LINK],
            'other steam page' => ['https://steamcommunity.com/groups/76561198000000001', InvalidSteamId::NOT_A_STEAM_LINK],
            'profile link with extra path' => ['https://steamcommunity.com/profiles/76561198000000001/games', InvalidSteamId::NOT_A_STEAM_LINK],
            'other scheme' => ['ftp://steamcommunity.com/profiles/76561198000000001', InvalidSteamId::NOT_A_STEAM_LINK],
        ];
    }

    #[DataProvider('acceptedInputs')]
    public function testAcceptedInputGivesTheSeventeenDigitId(string $input): void
    {
        $this->assertMatchesRegularExpression('/^\d{17}$/', SteamId::fromInput($input)->value);
    }

    public function testProfileLinkGivesTheIdFromItsPath(): void
    {
        $steamId = SteamId::fromInput('https://steamcommunity.com/profiles/76561198000000001/');

        $this->assertSame('76561198000000001', $steamId->value);
    }

    public function testOptionalInputThatIsEmptyGivesNoSteamId(): void
    {
        $this->assertNull(SteamId::fromOptionalInput(''));
    }

    public function testOptionalInputOfOnlyWhitespaceGivesNoSteamId(): void
    {
        $this->assertNull(SteamId::fromOptionalInput(" 	 "));
    }

    public function testOptionalInputWithIdGivesTheId(): void
    {
        $this->assertSame('76561198000000001', SteamId::fromOptionalInput(' 76561198000000001 ')?->value);
    }

    public function testOptionalInputThatIsInvalidStillThrows(): void
    {
        $this->expectException(InvalidSteamId::class);

        SteamId::fromOptionalInput('https://steamcommunity.com/id/someone');
    }

    #[DataProvider('rejectedInputs')]
    public function testRejectedInputThrowsItsErrorCode(string $input, string $expectedCode): void
    {
        try {
            SteamId::fromInput($input);
            $this->fail('Expected InvalidSteamId');
        } catch (InvalidSteamId $exception) {
            $this->assertSame($expectedCode, $exception->errorCode);
        }
    }
}
