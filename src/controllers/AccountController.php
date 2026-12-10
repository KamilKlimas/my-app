<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\CurrentUser;
use App\Http\Query;
use App\Http\Redirect;
use App\Model\User;
use App\Service\AccountService;
use App\View\View;

final class AccountController extends AppController
{
    public function __construct(
        private readonly View $view,
        private readonly CurrentUser $currentUser,
        private readonly AccountService $accountService,
    ) {
    }

    public function show(): void
    {
        $saved = (new Query($_GET))->string('saved', '') === '1';
        $this->renderForm($this->user()->steamId?->value ?? '', null, $saved ? 'account.saved' : null);
    }

    public function changeSteamId(): void
    {
        $input = trim((new Query($_POST))->string('steam_id', ''));
        $errorCode = $this->accountService->changeSteamId($this->user()->id, $input);

        if ($errorCode !== null) {
            http_response_code(422);
            $this->renderForm($input, $errorCode, null);

            return;
        }

        throw new Redirect('/account?saved=1');
    }

    private function user(): User
    {
        return $this->currentUser->user() ?? throw new \LogicException('AccountController requires a logged-in user');
    }

    private function renderForm(string $steamInput, ?string $errorCode, ?string $noticeKey): void
    {
        $this->view->render('account', [
            'pageTitle' => 'account.title',
            'activeNav' => 'account',
            'user' => $this->user(),
            'steamInput' => $steamInput,
            'errorCode' => $errorCode,
            'noticeKey' => $noticeKey,
        ]);
    }
}
