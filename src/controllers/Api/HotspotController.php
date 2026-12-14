<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\CurrentUser;
use App\Http\JsonResponse;
use App\Http\Query;
use App\Http\RadarMap;
use App\Service\DemoService;
use App\Service\HotspotService;

final class HotspotController extends AppController
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly DemoService $demoService,
        private readonly HotspotService $hotspotService,
        private readonly JsonResponse $json,
    ) {
    }

    public function index(): void
    {
        $user = $this->currentUser->user() ?? throw new \LogicException('HotspotController requires a logged-in user');
        $filter = $this->hotspotService->filterFor($user->id, new Query($_GET), $this->demoService->mapNamesFor($user->id));
        $report = $this->hotspotService->reportFor($user->id, $filter);
        $spots = [];

        foreach ($report['spots'] as $spot) {
            $spots[] = [
                'x' => $spot['x'],
                'y' => $spot['y'],
                'level' => $spot['level'],
                'deaths' => $spot['deaths'],
                'mainIssue' => $spot['issue']?->value,
            ];
        }

        $this->json->sendData([
            'map' => $report['map'] === null ? null : RadarMap::payload($report['map']),
            'filter' => $filter->queryValues(),
            'totalDeaths' => $report['totalDeaths'],
            'spots' => $spots,
        ]);
    }
}
