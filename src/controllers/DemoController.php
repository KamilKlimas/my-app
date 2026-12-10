<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\BadRequest;
use App\Http\CurrentUser;
use App\Http\NotFound;
use App\Http\Query;
use App\Http\Redirect;
use App\Http\UploadedFile;
use App\Model\Demo;
use App\Model\DemoStatus;
use App\Model\Duel;
use App\Model\InvalidSteamId;
use App\Model\SkippedDuel;
use App\Model\SteamId;
use App\Model\Tracking;
use App\Model\User;
use App\Repository\PatternRepository;
use App\Service\DemoService;
use App\Service\DemoUploadService;
use App\Service\DuelService;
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
        private readonly DuelService $duelService,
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

    public function choosePlayer(int $id): void
    {
        try {
            $steamId = SteamId::fromInput((new Query($_POST))->string('steam_id', ''));
        } catch (InvalidSteamId) {
            throw new BadRequest('steam_id must be a SteamID64');
        }

        if (!$this->duelService->choosePlayer($this->user()->id, $id, $steamId)) {
            throw new NotFound();
        }

        throw new Redirect('/demos/' . $id);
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
        $requestedDuelId = (new Query($_GET))->optionalInt('duel');
        $duels = $this->duelService->duelsFor($user->id, $demo->id);
        $selectedDuel = $this->duelService->selectDuel($duels, $requestedDuelId);

        if ($requestedDuelId !== null && $selectedDuel === null) {
            throw new NotFound();
        }

        $tracking = $this->duelService->trackingFor($user->id, $demo->id);
        $skipped = $this->duelService->skippedFor($user->id, $demo->id);

        $this->view->render('demo', [
            'pageTitle' => 'demo.title',
            'pageTitleParameters' => ['map' => $demo->mapName],
            'activeNav' => 'demos',
            'user' => $user,
            'demo' => $demo,
            'tracking' => $tracking,
            'players' => $tracking === Tracking::Tracked ? [] : $this->duelService->playersFor($user->id, $demo->id),
            'duels' => $duels,
            'trainableCount' => count(array_filter($duels, static fn (Duel $duel): bool => $duel->trainable)),
            'selectedDuel' => $selectedDuel,
            'skippedOwn' => array_values(array_filter($skipped, static fn (SkippedDuel $duel): bool => $duel->tracked)),
            'skippedTotal' => count($skipped),
            'repeats' =>$this->duelService->repeatsFor($user->id, $demo->id),
            'repeatDays' => PatternRepository::WINDOW_DAYS,
            'trackedPlayer' => $this->duelService->trackedPlayerFor($user->id, $demo->id),
            'durationMinutes' => $demo->durationSeconds === null ? null : (int) round($demo->durationSeconds / 60),
        ]);
    }
}
