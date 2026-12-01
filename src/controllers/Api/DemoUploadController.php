<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\CurrentUser;
use App\Http\JsonResponse;
use App\Http\UploadedFile;
use App\Model\DemoStatus;
use App\Service\DemoUploadService;

final class DemoUploadController extends AppController
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly DemoUploadService $uploadService,
        private readonly JsonResponse $json,
    ) {
    }

    public function create(): void
    {
        $user = $this->currentUser->user() ?? throw new \LogicException('DemoUploadController requires a logged-in user');
        $result = $this->uploadService->upload($user->id, UploadedFile::fromFiles($_FILES, 'demo'));

        if ($result->errorCode !== null) {
            $this->json->sendRejected($result->errorCode);

            return;
        }

        $this->json->sendAccepted(['id' => $result->demoId, 'status' => DemoStatus::Pending->value]);
    }
}
