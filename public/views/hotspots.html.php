<?php require __DIR__ . '/partials/header.html.php'; ?>

    <main>
        <header>
            <h1><?= $e($t('hotspots.title')) ?></h1>
            <p><?= $e($t('hotspots.lead')) ?></p>
        </header>

        <?php if ($mapName === null): ?>
            <p><?= $e($t('hotspots.empty.no_demos')) ?> <a href="/demos"><?= $e($t('hotspots.empty.upload')) ?></a></p>
        <?php else: ?>
            <section aria-labelledby="filters-heading">
                <h2 id="filters-heading"><?= $e($t('hotspots.filters')) ?></h2>
                <form method="get" action="/hotspots">
                    <?php foreach ($filters as $name => $filter): ?>
                        <p>
                            <label for="filter-<?= $e($name) ?>"><?= $e($t($filter['label'])) ?></label>
                            <select id="filter-<?= $e($name) ?>" name="<?= $e($name) ?>">
                                <?php foreach ($filter['options'] as $value => $labelKey): ?>
                                    <option value="<?= $e($value) ?>"<?= (string) $value === $filter['selected'] ? ' selected' : '' ?>>
                                        <?= $e($labelKey === null ? $value : $t($labelKey)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </p>
                    <?php endforeach; ?>
                    <button type="submit"><?= $e($t('hotspots.apply')) ?></button>
                </form>
                <p><code class="code-wrap">/hotspots?<?= $e($query) ?></code></p>
            </section>

            <?php if ($totalDeaths === 0): ?>
                <p role="status"><?= $e($t('hotspots.empty.no_duels')) ?></p>
            <?php else: ?>
                <section aria-labelledby="radar-heading">
                    <h2 id="radar-heading">
                        <?= $e($t('hotspots.radar.heading', ['map' => $mapName, 'count' => (int) $totalDeaths, 'period' => $t($periodKey)])) ?>
                    </h2>

                    <figure class="radar" data-radar="hotspots" hidden>
                        <?php $radarLabel = $t('hotspots.radar.label', ['map' => $mapName]); ?>
                        <?php require __DIR__ . '/partials/radar.html.php'; ?>
                        <figcaption class="radar__caption">
                            <p><?= $e($t('hotspots.radar.legend')) ?></p>
                            <p><?= $e($t('hotspots.radar.colour')) ?></p>
                            <ul class="radar__legend">
                                <?php foreach (\App\Model\DiagnosisCode::cases() as $code): ?>
                                    <li><span class="radar-key radar-key--<?= $e($code->value) ?>" aria-hidden="true"></span><?= $e($t('issue.' . $code->value)) ?></li>
                                <?php endforeach; ?>
                                <li><span class="radar-key radar-key--neutral" aria-hidden="true"></span><?= $e($t('hotspots.issue_none')) ?></li>
                            </ul>
                        </figcaption>
                    </figure>

                    <h3><?= $e($t('hotspots.spots')) ?></h3>
                    <ol>
                        <?php foreach ($spots as $spot): ?>
                            <li><?= $e($t('hotspots.spot_summary', [
                                'spot' => $t('hotspots.spot', ['x' => $spot['cellX'], 'y' => $spot['cellY'], 'level' => $spot['level']]),
                                'deaths' => $t('hotspots.deaths', ['count' => $spot['deaths']]),
                                'issue' => $spot['issue'] === null ? $t('hotspots.issue_none') : $t('issue.' . $spot['issue']->value),
                            ])) ?></li>
                        <?php endforeach; ?>
                    </ol>
                    <p><small><?= $e($t('hotspots.source')) ?> <code>v_death_hotspots</code></small></p>
                </section>

                <section aria-labelledby="top-spots-heading">
                    <h2 id="top-spots-heading"><?= $e($t('hotspots.top')) ?></h2>
                    <p><?= $e($t('hotspots.top_note')) ?></p>
                    <table>
                        <thead>
                            <tr>
                                <th scope="col"><?= $e($t('hotspots.column.spot')) ?></th>
                                <th scope="col"><?= $e($t('hotspots.column.deaths')) ?></th>
                                <th scope="col"><?= $e($t('hotspots.column.issue')) ?></th>
                                <th scope="col"><?= $e($t('common.action')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topSpots as $spot): ?>
                                <?php $spotName = $t('hotspots.spot', ['x' => $spot['cellX'], 'y' => $spot['cellY'], 'level' => $spot['level']]); ?>
                                <tr data-radar-row>
                                    <th scope="row">
                                        <button type="button" class="radar-spot" disabled aria-pressed="false"
                                                aria-label="<?= $e($t('hotspots.highlight', ['spot' => $spotName])) ?>"
                                                data-radar-spot data-x="<?= $e($spot['x']) ?>" data-y="<?= $e($spot['y']) ?>"
                                                data-level="<?= (int) $spot['level'] ?>" data-deaths="<?= (int) $spot['deaths'] ?>"><?= $e($spotName) ?></button>
                                    </th>
                                    <td><?= (int) $spot['deaths'] ?></td>
                                    <td>
                                        <?php if ($spot['issue'] === null): ?>
                                            <?= $e($t('hotspots.issue_none')) ?>
                                        <?php else: ?>
                                            <?= $e($t('issue.' . $spot['issue']->value)) ?> (<?= (int) $spot['issueShare'] ?>%)
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($spot['trainable']): ?>
                                            <button type="button" disabled><?= $e($t('hotspots.train')) ?></button>
                                        <?php else: ?>
                                            &mdash;
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><small><?= $e($t('hotspots.showing', ['shown' => count($topSpots), 'total' => count($spots)])) ?></small></p>
                </section>

                <section aria-labelledby="causes-heading">
                    <h2 id="causes-heading"><?= $e($t('hotspots.causes')) ?></h2>
                    <p><?= $e($t('hotspots.causes_note')) ?></p>
                    <ul>
                        <?php foreach ($causes as $cause): ?>
                            <li>
                                <label for="cause-<?= $e($cause['code']->value) ?>"><?= $e($t('issue.' . $cause['code']->value)) ?></label>
                                <meter id="cause-<?= $e($cause['code']->value) ?>" min="0" max="100" value="<?= (int) $cause['share'] ?>">
                                    <?= (int) $cause['share'] ?>%
                                </meter>
                                <span><?= (int) $cause['share'] ?>%</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p><small><?= $e($t('hotspots.source')) ?> <code>v_death_hotspots</code></small></p>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

<?php require __DIR__ . '/partials/footer.html.php'; ?>
