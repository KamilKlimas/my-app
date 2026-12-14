<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Demo;
use App\Model\DemoPlayer;
use App\Model\Outcome;
use App\Model\SteamId;
use App\Model\Tracking;

interface DemoRepository
{
    /** @return list<Demo> newest upload first; an outcome keeps only ready demos the tracked player won or lost */
    public function findForUser(int $userId, ?string $mapName, ?Outcome $outcome): array;

    public function findOwned(int $userId, int $demoId): ?Demo;

    public function countForUser(int $userId): int;

    /** Demos still waiting for the worker (pending or processing). */
    public function countActiveForUser(int $userId): int;

    /** @return int the id of the new pending demo */
    public function create(int $userId, string $filePath): int;

    /** @return list<string> */
    public function mapNamesForUser(int $userId): array;

    public function countReadyForUser(int $userId): int;

    /** Ready demos whose tracked player is in the demo. */
    public function countTrackedForUser(int $userId): int;

    /** @return list<DemoPlayer> empty when the demo is missing or not the user's */
    public function playersFor(int $userId, int $demoId): array;

    /** null when the demo is missing, not the user's, not ready or nobody in it is tracked */
    public function trackedPlayerFor(int $userId, int $demoId): ?DemoPlayer;

    /** @return array<int, DemoPlayer> demo id => the tracked player, only ready demos where someone is tracked */
    public function trackedPlayersForUser(int $userId): array;

    /** null when the demo is missing, not the user's or not ready */
    public function trackingFor(int $userId, int $demoId): ?Tracking;

    /** @return bool false when the demo is not the user's ready demo or the player is not in it */
    public function setTrackedPlayer(int $userId, int $demoId, SteamId $steamId): bool;
}
