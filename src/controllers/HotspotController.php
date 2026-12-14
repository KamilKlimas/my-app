<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\CurrentUser;
use App\Http\Query;
use App\Model\DiagnosisCode;
use App\Model\User;
use App\Service\DemoService;
use App\Service\HotspotFilter;
use App\Service\HotspotService;
use App\View\View;

final class HotspotController extends AppController
{
    public function __construct(
        private readonly View $view,
        private readonly CurrentUser $currentUser,
        private readonly DemoService $demoService,
        private readonly HotspotService $hotspotService,
    ) {
    }

    public function index(): void
    {
        $user = $this->user();
        $mapNames = $this->demoService->mapNamesFor($user->id);
        $filter = HotspotFilter::fromQuery(
            new Query($_GET),
            $mapNames,
            $this->hotspotService->firstMapWithDeathsFor($user->id),
        );
        $selected = $filter->queryValues();
        $report = $this->hotspotService->reportFor($user->id, $filter);

        $this->view->render('hotspots', [
            'pageTitle' => 'hotspots.title',
            'activeNav' => 'hotspots',
            'user' => $user,
            'filters' => $this->filters($mapNames, $selected),
            'query' => http_build_query($selected),
            'mapName' => $report['map']?->name,
            'periodKey' => 'hotspots.period.' . $selected['days'],
            'totalDeaths' => $report['totalDeaths'],
            'spots' => $report['spots'],
            'topSpots' => $report['top'],
            'causes' => $report['causes'],
        ]);
    }

    private function user(): User
    {
        return $this->currentUser->user() ?? throw new \LogicException('HotspotController requires a logged-in user');
    }

    /**
     * @param list<string> $mapNames
     * @param array{map: string, days: string, issue: string, side: string} $selected
     * @return array<string, array{label: string, options: array<string, ?string>, selected: string}>
     */
    private function filters(array $mapNames, array $selected): array
    {
        $options = [
            'map' => array_fill_keys($mapNames, null),
            'days' => [],
            'issue' => [HotspotFilter::ALL => 'hotspots.filter.issue.all'],
            'side' => [HotspotFilter::BOTH_SIDES => 'hotspots.filter.side.both'],
        ];

        foreach ([...HotspotFilter::PERIODS, HotspotFilter::ALL] as $days) {
            $options['days'][$days] = 'hotspots.period.' . $days;
        }
        foreach (DiagnosisCode::cases() as $code) {
            $options['issue'][$code->value] = 'issue.' . $code->value;
        }
        foreach (array_keys(HotspotFilter::SIDES) as $side) {
            $options['side'][$side] = 'hotspots.filter.side.' . $side;
        }

        $labels = ['map' => 'common.map', 'days' => 'hotspots.filter.period', 'issue' => 'hotspots.filter.issue', 'side' => 'hotspots.filter.side'];
        $filters = [];
        foreach ($labels as $name => $label) {
            $filters[$name] = ['label' => $label, 'options' => $options[$name], 'selected' => $selected[$name]];
        }

        return $filters;
    }
}
