<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\CurrentUser;
use App\Http\JsonResponse;
use App\Http\NotFound;
use App\Http\RadarMap;
use App\Service\DuelService;

final class DuelController extends AppController
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly DuelService $duelService,
        private readonly JsonResponse $json,
    ) {
    }

    public function show(int $id): void
    {
        $user = $this->currentUser->user() ?? throw new \LogicException('DuelController requires a logged-in user');
        $radar = $this->duelService->radarFor($user->id, $id) ?? throw new NotFound();
        $otherDeaths = [];

        foreach ($radar['otherDeaths'] as $death) {
            $otherDeaths[] = [...$death, 'side' => $death['side']->value];
        }

        $this->json->sendData([
            'map' => RadarMap::payload($radar['map']),
            'trainable' => $radar['trainable'],
            'you' => $radar['you'],
            'death' => $radar['death'],
            'killer' => $radar['killer'],
            'otherDeaths' => $otherDeaths,
        ]);
    }
}
