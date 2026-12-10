<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\I18n\Locale;
use App\Model\Role;
use App\Model\User;
use App\Service\AccountService;
use App\Tests\Unit\Fixture\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class AccountServiceTest extends TestCase
{
    private InMemoryUserRepository $repository;
    private AccountService $accountService;

    protected function setUp(): void
    {
        $this->repository = new InMemoryUserRepository();
        $this->repository->add(new User(1, 'player@example.com', 'Player', 'hash', Role::User, Locale::Pl, null));
        $this->repository->add(new User(2, 'other@example.com', 'Other', 'hash', Role::User, Locale::Pl, null));
        $this->accountService = new AccountService($this->repository);
    }

    public function testChangeLocaleStoresNewLocaleForThatUser(): void
    {
        $this->accountService->changeLocale(1, Locale::En);

        $this->assertSame(Locale::En, $this->repository->findById(1)?->locale);
    }

    public function testChangeLocaleLeavesOtherUsersUnchanged(): void
    {
        $this->accountService->changeLocale(1, Locale::En);

        $this->assertSame(Locale::Pl, $this->repository->findById(2)?->locale);
    }

    public function testChangeLocaleForUnknownIdChangesNobody(): void
    {
        $this->accountService->changeLocale(99, Locale::En);

        $this->assertSame(Locale::Pl, $this->repository->findById(1)?->locale);
        $this->assertSame(Locale::Pl, $this->repository->findById(2)?->locale);
    }

    public function testChangeSteamIdStoresTheIdAndReportsNoError(): void
    {
        $this->assertNull($this->accountService->changeSteamId(1, '76561198000000001'));
        $this->assertSame('76561198000000001', $this->repository->findById(1)?->steamId?->value);
    }

    public function testChangeSteamIdFromProfileLinkStoresTheSeventeenDigits(): void
    {
        $this->accountService->changeSteamId(1, 'https://steamcommunity.com/profiles/76561198000000001');

        $this->assertSame('76561198000000001', $this->repository->findById(1)?->steamId?->value);
    }

    public function testChangeSteamIdWithEmptyInputClearsTheId(): void
    {
        $this->accountService->changeSteamId(1, '76561198000000001');

        $this->assertNull($this->accountService->changeSteamId(1, ''));
        $this->assertNull($this->repository->findById(1)?->steamId);
    }

    public function testChangeSteamIdWithInvalidInputReturnsCodeAndKeepsOldId(): void
    {
        $this->accountService->changeSteamId(1, '76561198000000001');

        $this->assertSame('steam_out_of_range', $this->accountService->changeSteamId(1, '7656119800000000'));
        $this->assertSame('76561198000000001', $this->repository->findById(1)?->steamId?->value);
    }

    public function testChangeSteamIdLeavesOtherUsersUnchanged(): void
    {
        $this->accountService->changeSteamId(1, '76561198000000001');

        $this->assertNull($this->repository->findById(2)?->steamId);
    }

    public function testChangeLocaleKeepsTheSteamId(): void
    {
        $this->accountService->changeSteamId(1, '76561198000000001');
        $this->accountService->changeLocale(1, Locale::En);

        $this->assertSame('76561198000000001', $this->repository->findById(1)?->steamId?->value);
    }
}
