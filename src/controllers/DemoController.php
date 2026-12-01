<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\CurrentUser;
use App\Http\NotFound;
use App\Http\Query;
use App\Http\Redirect;
use App\Http\UploadedFile;
use App\Model\Demo;
use App\Model\DemoStatus;
use App\Model\User;
use App\Service\DemoService;
use App\Service\DemoUploadService;
use App\View\View;

final class DemoController extends AppController
{
    private const STATS = ['demosAnalysed' => 18, 'lostDuels' => 214, 'trainableDuels' => 137];

    // Ordered by share; the first one is the "Top issue" on /demos. Tone picks the colour in CSS.
    private const ISSUES = [
        ['code' => 'moving', 'share' => 31, 'tone' => 'danger'],
        ['code' => 'crosshair', 'share' => 24, 'tone' => 'accent'],
        ['code' => 'blind_angle', 'share' => 18, 'tone' => 'info'],
        ['code' => 'weapon_matchup', 'share' => 15, 'tone' => 'success'],
    ];

    private const OUTCOMES = ['all', 'win', 'loss'];

    public function __construct(
        private readonly View $view,
        private readonly CurrentUser $currentUser,
        private readonly DemoService $demoService,
        private readonly DemoUploadService $uploadService,
    ) {
    }

    public function index(): void
    {
        $uploaded = (new Query($_GET))->string('uploaded', '') === '1';

        $this->renderList($uploaded ? 'demos.uploaded' : null, null);
    }

    public function upload(): void
    {
        $file = UploadedFile::fromFiles($_FILES, 'demo');
        $result = $this->uploadService->upload($this->user()->id, $file);

        if ($result->errorCode !== null) {
            http_response_code(422);
            $this->renderList(null, $result->errorCode);

            return;
        }

        throw new Redirect('/demos?uploaded=1');
    }

    public function show(int $id): void
    {
        $user = $this->user();
        $demo = $this->demoService->findFor($user->id, $id);

        if ($demo === null || $demo->status !== DemoStatus::Ready) {
            throw new NotFound();
        }

        $this->renderDemo($demo, $user);
    }

    private function user(): User
    {
        return $this->currentUser->user() ?? throw new \LogicException('DemoController requires a logged-in user');
    }

    /**
     * @param list<string> $mapNames
     * @return array{map: string, outcome: string}
     */
    private function selectedFilters(array $mapNames): array
    {
        $query = new Query($_GET);
        $map = $query->string('map', 'all');
        $outcome = $query->string('outcome', 'all');

        return [
            'map' => in_array($map, $mapNames, true) ? $map : 'all',
            'outcome' => in_array($outcome, self::OUTCOMES, true) ? $outcome : 'all',
        ];
    }

    private function renderList(?string $noticeKey, ?string $uploadErrorCode): void
    {
        $user = $this->user();
        $mapNames = $this->demoService->mapNamesFor($user->id);
        $filters = $this->selectedFilters($mapNames);
        $demos = $this->demoService->listFor($user->id, $filters['map'] === 'all' ? null : $filters['map']);

        $this->view->render('demos', [
            'pageTitle' => 'demos.title',
            'activeNav' => 'demos',
            'user' => $user,
            'stats' => self::STATS + [
                'duelsPerMatch' => round(self::STATS['lostDuels'] / self::STATS['demosAnalysed'], 1),
                'convertedPercent' => (int) round(self::STATS['trainableDuels'] / self::STATS['lostDuels'] * 100),
                'topIssue' => self::ISSUES[0],
            ],
            'noticeKey' => $noticeKey,
            'uploadErrorCode' => $uploadErrorCode,
            'uploadErrorCodes' => DemoUploadService::ERROR_CODES,
            'uploadLimits' => [
                'max' => intdiv(DemoUploadService::MAX_BYTES, 1024 * 1024),
                'maxBytes' => DemoUploadService::MAX_BYTES,
                'count' => DemoUploadService::MAX_ACTIVE_DEMOS,
            ],
            'filters' => $filters,
            'mapNames' => $mapNames,
            'outcomeOptions' => self::OUTCOMES,
            'demos' => $demos,
            'totalDemos' => $this->demoService->totalFor($user->id),
        ]);
    }

    private function renderDemo(Demo $demo, User $user): void
    {
        $duels = [
            ['round' => 3, 'time' => '1:12', 'weapons' => 'AK-47 vs AWP', 'you' => 'Top Mid', 'enemy' => 'Window',
                'tags' => [['crosshair_off', ['degrees' => 14]], ['peeked_awp', []]], 'trainable' => true, 'note' => null],
            ['round' => 5, 'time' => '0:48', 'weapons' => 'AK-47 vs M4A1-S', 'you' => 'A Ramp', 'enemy' => 'A Site',
                'tags' => [['moving', []], ['crosshair_off', ['degrees' => 6]]], 'trainable' => true,
                'note' => ['repeats', ['count' => 3, 'days' => 30]]],
            ['round' => 8, 'time' => '1:31', 'weapons' => 'Galil AR vs M4A4', 'you' => 'B Approach', 'enemy' => 'B Site',
                'tags' => [['crosshair_off', ['degrees' => 21]]], 'trainable' => true, 'note' => null],
            ['round' => 11, 'time' => '0:12', 'weapons' => 'AK-47 vs M4A4', 'you' => 'Connector', 'enemy' => 'CT Spawn',
                'tags' => [['flashed', ['seconds' => 1.4]]], 'trainable' => false, 'note' => ['excluded_flashed', []]],
            ['round' => 14, 'time' => '1:05', 'weapons' => 'AK-47 vs USP-S', 'you' => 'A Site', 'enemy' => null,
                'tags' => [['killed_from_behind', []]], 'trainable' => false, 'note' => ['excluded_not_trainable', []]],
        ];

        $requestedRound = (int) (new Query($_GET))->string('round', '5');
        $selectedDuel = $duels[1];

        foreach ($duels as $duel) {
            if ($duel['round'] === $requestedRound) {
                $selectedDuel = $duel;
            }
        }

        $this->view->render('demo', [
            'pageTitle' => 'demo.title',
            'pageTitleParameters' => ['map' => $demo->mapName],
            'activeNav' => 'demos',
            'user' => $user,
            'demo' => $demo,
            'lostDuels' => count($duels),
            'match' => ['mode' => 'Premier', 'rounds' => 23, 'parsedIn' => 48],
            'trainableCount' => 6,
            'selectedCount' => 4,
            'duels' => $duels,
            'selectedDuel' => $selectedDuel,
            'metrics' => [
                ['code' => 'crosshair_offset', 'value' => 6, 'unit' => '°'],
                ['code' => 'speed_at_shot', 'value' => 138, 'unit' => 'u/s'],
                ['code' => 'time_to_damage', 'value' => 410, 'unit' => 'ms'],
                ['code' => 'enemies_with_sight', 'value' => 1, 'unit' => ''],
            ],
            'verdict' => 'counter_strafe',
        ]);
    }
}
