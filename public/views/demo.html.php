<?php
use App\Model\Tracking;

require __DIR__ . '/partials/header.html.php';

$playedAt = $demo->playedAt;
assert($demo->mapName !== null);
?>

    <main>
        <nav aria-label="<?= $e($t('demo.breadcrumb')) ?>">
            <ol>
                <li><a href="/demos"><?= $e($t('demos.heading')) ?></a></li>
                <li><?= $e($demo->mapName) ?></li>
                <li>
                    <?php if ($playedAt !== null): ?>
                        <time datetime="<?= $e($playedAt->format(DATE_ATOM)) ?>"><?= $e($t('common.date', ['at' => $playedAt])) ?></time>
                    <?php else: ?>
                        &mdash;
                    <?php endif; ?>
                </li>
            </ol>
        </nav>

        <header>
            <h1>
                <?= $e($demo->mapName) ?>
            </h1>
            <p>
                <?php if ($playedAt !== null): ?>
                    <time datetime="<?= $e($playedAt->format(DATE_ATOM)) ?>"><?= $e($t('common.date_time', ['at' => $playedAt])) ?></time>
                <?php else: ?>
                    &mdash;
                <?php endif; ?>
                <?php if ($demo->roundsPlayed !== null): ?>
                    &middot; <?= $e($t('demo.rounds', ['count' => $demo->roundsPlayed])) ?>
                <?php endif; ?>
                <?php if ($trackedPlayer !== null): ?>
                    &middot; <?= $e($t('demo.score', ['score' => $t('common.score', ['own' => $trackedPlayer->scoreOwn, 'enemy' => $trackedPlayer->scoreEnemy])])) ?>
                <?php endif; ?>
                <?php if ($durationMinutes !== null): ?>
                    &middot; <?= $e($t('demo.duration', ['minutes' => $durationMinutes])) ?>
                <?php endif; ?>
            </p>
            <dl>
                <div>
                    <dt><?= $e($t('demos.column.lost')) ?></dt>
                    <dd><?= count($duels) ?></dd>
                </div>
                <div>
                    <dt><?= $e($t('demo.trainable')) ?></dt>
                    <dd><?= (int) $trainableCount ?></dd>
                </div>
            </dl>
            <form method="post" action="/demos/<?= (int) $demo->id ?>/training-set">
                <?php require __DIR__ . '/partials/csrf-field.html.php'; ?>
                <button type="submit" disabled><?= $e($t('demo.build_set', ['count' => (int) $trainableCount])) ?></button>
            </form>
        </header>

        <?php require __DIR__ . '/partials/steam-id-banner.html.php'; ?>

        <?php if ($tracking !== Tracking::Tracked): ?>
            <section class="player-pick" aria-labelledby="player-heading">
                <h2 id="player-heading"><?= $e($t('demo.player.heading')) ?></h2>
                <p class="player-pick__lead"><?= $e($t($tracking === Tracking::NoSteamId ? 'demo.player.no_steam_id' : 'demo.player.not_in_demo')) ?></p>

                <?php if ($players !== []): ?>
                    <form class="player-pick__form" method="post" action="/demos/<?= (int) $demo->id ?>/player">
                        <?php require __DIR__ . '/partials/csrf-field.html.php'; ?>
                        <label class="player-pick__label" for="tracked-player"><?= $e($t('demo.player.label')) ?></label>
                        <select class="filters__select" id="tracked-player" name="steam_id">
                            <?php foreach ($players as $player): ?>
                                <option value="<?= $e($player->steamId->value) ?>"><?= $e($player->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="button button--small" type="submit"><?= $e($t('demo.player.submit')) ?></button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($selectedDuel !== null): ?>
            <section class="duel-radar" aria-labelledby="radar-heading" data-radar="duel" data-duel-id="<?= (int) $selectedDuel->id ?>" hidden>
                <h2 id="radar-heading" data-radar-title><?= $e($t('demo.round_heading', ['round' => $selectedDuel->roundNumber])) ?></h2>
                <p data-radar-weapons><?= $e($t('demo.weapons', ['victim' => $selectedDuel->victimWeapon, 'killer' => $selectedDuel->killerWeapon])) ?><?php if ($selectedDuel->deathLevel === 1): ?> &middot; <?= $e($t('demo.level_lower')) ?><?php endif; ?></p>

                <figure class="radar">
                    <?php $radarLabel = $t('demo.radar.label', ['map' => $demo->mapName]); ?>
                    <?php require __DIR__ . '/partials/radar.html.php'; ?>
                    <figcaption class="radar__caption">
                        <ul class="radar__legend">
                            <li><span class="radar-key radar-key--you" aria-hidden="true"></span><?= $e($t('demo.legend.you')) ?></li>
                            <li><span class="radar-key radar-key--killer" aria-hidden="true"></span><?= $e($t('demo.legend.enemy')) ?></li>
                            <li><span class="radar-key radar-key--sight" aria-hidden="true"></span><?= $e($t('demo.legend.sight')) ?></li>
                            <li><span class="radar-key radar-key--death" aria-hidden="true"></span><?= $e($t('demo.legend.death')) ?></li>
                            <li><span class="radar-key radar-key--ct" aria-hidden="true"></span><?= $e($t('demo.legend.other_ct')) ?></li>
                            <li><span class="radar-key radar-key--t" aria-hidden="true"></span><?= $e($t('demo.legend.other_t')) ?></li>
                        </ul>
                        <small><?= $e($t('demo.radar.note')) ?></small>
                    </figcaption>
                </figure>
            </section>
        <?php endif; ?>

        <section aria-labelledby="duels-heading">
            <h2 id="duels-heading"><?= $e($t('demos.column.lost')) ?></h2>

            <?php if ($duels === []): ?>
                <p><?= $e($t('demo.no_duels')) ?></p>
            <?php else: ?>
                <p><?= $e($t('demo.duels_shown', ['shown' => count($duels), 'total' => count($duels)])) ?></p>

                <form method="post" action="/demos/<?= (int) $demo->id ?>/training-set">
                    <?php require __DIR__ . '/partials/csrf-field.html.php'; ?>
                    <ol>
                        <?php foreach ($duels as $duel): ?>
                            <?php $weapons = $t('demo.weapons', ['victim' => $duel->victimWeapon, 'killer' => $duel->killerWeapon]); ?>
                            <li class="duel-item" data-duel="<?= (int) $duel->id ?>"<?= $duel->id === $selectedDuel?->id ? ' aria-current="true"' : '' ?>
                                data-radar-announcement="<?= $e($t('demo.radar.shown', ['round' => $duel->roundNumber, 'weapons' => $weapons])) ?>">
                                <article>
                                    <header>
                                        <h3>
                                            <a href="/demos/<?= (int) $demo->id ?>?duel=<?= (int) $duel->id ?>" data-duel-link="<?= (int) $duel->id ?>"><?= $e($t('demo.round_heading', ['round' => $duel->roundNumber])) ?></a>
                                        </h3>
                                        <p data-duel-weapons><?= $e($weapons) ?><?php if ($duel->deathLevel === 1): ?> &middot; <?= $e($t('demo.level_lower')) ?><?php endif; ?></p>
                                    </header>
                                    <dl class="duel-metrics">
                                        <?php foreach ([
                                            ['crosshair_offset', $duel->contact?->crosshairOffsetDeg, '°'],
                                            ['speed_at_shot', $duel->speedAtShot, 'u/s'],
                                            ['time_to_damage', $duel->timeToDamageMs, 'ms'],
                                            ['enemies_with_sight', $duel->enemiesInvolved, ''],
                                        ] as [$metric, $value, $unit]): ?>
                                            <div>
                                                <dt><?= $e($t('demo.metric.' . $metric)) ?></dt>
                                                <dd>
                                                    <?php if ($value === null): ?>
                                                        &mdash;
                                                    <?php else: ?>
                                                        <?= (int) round($value) ?> <small><?= $e($unit) ?></small>
                                                    <?php endif; ?>
                                                </dd>
                                            </div>
                                        <?php endforeach; ?>
                                    </dl>
                                    <ul>
                                        <?php foreach ($duel->diagnoses as $diagnosis): ?>
                                            <li><?= $e($t('diagnosis.' . $diagnosis->code->value, $diagnosis->measuredValue === null || $diagnosis->threshold === null
                                                ? []
                                                : ['value' => $diagnosis->measuredValue, 'limit' => $diagnosis->threshold])) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <p>
                                        <input type="checkbox" id="duel-<?= (int) $duel->id ?>"
                                               name="duels[]" value="<?= (int) $duel->id ?>"
                                               <?= $duel->trainable ? 'checked' : 'disabled' ?>>
                                        <label for="duel-<?= (int) $duel->id ?>">
                                            <?= $e($t($duel->trainable ? 'demo.add_to_set' : 'demo.not_trainable')) ?>
                                        </label>
                                        <?php if (isset($repeats[$duel->id])): ?>
                                            <small><?= $e($t('demo.repeats', ['count' => $repeats[$duel->id], 'days' => $repeatDays])) ?></small>
                                        <?php endif; ?>
                                        <?php if (!$duel->trainable): ?>
                                            <small><?= $e($t($duel->flashed ? 'tag.excluded_flashed' : 'tag.excluded_not_trainable')) ?></small>
                                        <?php endif; ?>
                                    </p>
                                </article>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </form>
            <?php endif; ?>
        </section>

        <?php if ($skippedTotal > 0): ?>
            <details class="skipped">
                <summary class="skipped__summary"><?= $e($t('demo.skipped.summary', ['count' => (int) $skippedTotal])) ?></summary>
                <p class="skipped__text"><?= $e($t('demo.skipped.lead')) ?></p>
                <?php if ($skippedOwn === []): ?>
                    <p class="skipped__text"><?= $e($t('demo.skipped.none_yours')) ?></p>
                <?php else: ?>
                    <ul class="skipped__list">
                        <?php foreach ($skippedOwn as $skippedDuel): ?>
                            <li><?= $e($t('demo.skipped.item', [
                                'round' => $skippedDuel->roundNumber,
                                'reason' => $t('skipped.reason.' . $skippedDuel->reason->value),
                                'tick' => $skippedDuel->missingTick,
                            ])) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </details>
        <?php endif; ?>
    </main>

<?php require __DIR__ . '/partials/footer.html.php'; ?>
