<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\CurrentUser;
use App\Http\JsonResponse;
use App\Http\NotFound;
use App\Service\DemoService;

final class DemoStatusController extends AppController
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly DemoService $demoService,
        private readonly JsonResponse $json,
    ) {
    }

    public function show(int $id): void
    {
        $user = $this->currentUser->user() ?? throw new \LogicException('DemoStatusController requires a logged-in user');
        $status = $this->demoService->statusFor($user->id, $id);

        if ($status === null) {
            throw new NotFound();
        }

        $this->json->sendData($status);
    }
}
