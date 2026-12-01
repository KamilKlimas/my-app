<?php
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
                &middot; <?= $e($match['mode']) ?>
                &middot; <?= $e($t('demo.rounds', ['count' => (int) $match['rounds']])) ?>
                &middot; <?= $e($t('demo.parsed_in', ['seconds' => (int) $match['parsedIn']])) ?>
            </p>
            <dl>
                <div>
                    <dt><?= $e($t('demos.column.lost')) ?></dt>
                    <dd><?= (int) $lostDuels ?></dd>
                </div>
                <div>
                    <dt><?= $e($t('demo.trainable')) ?></dt>
                    <dd><?= (int) $trainableCount ?></dd>
                </div>
            </dl>
            <form method="post" action="/demos/<?= (int) $demo->id ?>/training-set">
                <?php require __DIR__ . '/partials/csrf-field.html.php'; ?>
                <button type="submit"><?= $e($t('demo.build_set', ['count' => (int) $selectedCount])) ?></button>
            </form>
        </header>

        <section aria-labelledby="radar-heading">
            <h2 id="radar-heading"><?= $e($t('demo.round_heading', ['round' => (int) $selectedDuel['round'], 'time' => $selectedDuel['time']])) ?></h2>
            <p><?= $e($selectedDuel['weapons']) ?></p>

            <figure>
                <div role="img" aria-label="<?= $e($t('demo.radar.label', ['map' => $demo->mapName])) ?>">
                    <?= $e($t('demo.radar.placeholder', ['map' => $demo->mapName])) ?>
                </div>
                <figcaption>
                    <ul>
                        <li><?= $e($t('demo.legend.you')) ?></li>
                        <li><?= $e($t('demo.legend.enemy')) ?></li>
                        <li><?= $e($t('demo.legend.sight')) ?></li>
                        <li><?= $e($t('demo.legend.other_deaths')) ?></li>
                    </ul>
                    <small><?= $e($t('demo.radar.note')) ?></small>
                </figcaption>
            </figure>

            <h3><?= $e($t('demo.metrics')) ?></h3>
            <dl>
                <?php foreach ($metrics as $metric): ?>
                    <div>
                        <dt><?= $e($t('demo.metric.' . $metric['code'])) ?></dt>
                        <dd><?= (int) $metric['value'] ?> <small><?= $e($metric['unit']) ?></small></dd>
                    </div>
                <?php endforeach; ?>
            </dl>

            <p><strong><?= $e($t('demo.verdict')) ?></strong> <?= $e($t('demo.verdict.' . $verdict)) ?></p>
        </section>

        <section aria-labelledby="duels-heading">
            <h2 id="duels-heading"><?= $e($t('demos.column.lost')) ?></h2>
            <p><?= $e($t('demo.duels_shown', ['shown' => count($duels), 'total' => (int) $lostDuels])) ?></p>

            <form method="post" action="/demos/<?= (int) $demo->id ?>/training-set">
                <?php require __DIR__ . '/partials/csrf-field.html.php'; ?>
                <ol>
                    <?php foreach ($duels as $duel): ?>
                        <li<?= $duel['round'] === $selectedDuel['round'] ? ' aria-current="true"' : '' ?>>
                            <article>
                                <header>
                                    <h3>
                                        <a href="/demos/<?= (int) $demo->id ?>?round=<?= (int) $duel['round'] ?>">
                                            R<?= (int) $duel['round'] ?> &middot; <?= $e($duel['time']) ?>
                                        </a>
                                    </h3>
                                    <p><?= $e($duel['weapons']) ?></p>
                                </header>
                                <p><?= $e($duel['enemy'] === null
                                    ? $t('demo.positions_behind', ['you' => $duel['you']])
                                    : $t('demo.positions', ['you' => $duel['you'], 'enemy' => $duel['enemy']])) ?></p>
                                <ul>
                                    <?php foreach ($duel['tags'] as [$tag, $tagParameters]): ?>
                                        <li><?= $e($t('tag.' . $tag, $tagParameters)) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                <p>
                                    <input type="checkbox" id="duel-<?= (int) $duel['round'] ?>"
                                           name="rounds[]" value="<?= (int) $duel['round'] ?>"
                                           <?= $duel['trainable'] ? 'checked' : 'disabled' ?>>
                                    <label for="duel-<?= (int) $duel['round'] ?>">
                                        <?= $e($t($duel['trainable'] ? 'demo.add_to_set' : 'demo.not_trainable')) ?>
                                    </label>
                                    <?php if ($duel['note'] !== null): ?>
                                        <small><?= $e($t('tag.' . $duel['note'][0], $duel['note'][1])) ?></small>
                                    <?php endif; ?>
                                </p>
                            </article>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </form>
        </section>
    </main>

<?php require __DIR__ . '/partials/footer.html.php'; ?>
