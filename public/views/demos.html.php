<?php
use App\Model\Demo;
use App\Model\DemoStatus;

require __DIR__ . '/partials/header.html.php';
?>

    <main class="page">
        <header class="page-header">
            <div>
                <h1 class="page-title"><?= $e($t('demos.heading')) ?> <span class="live-badge"><?= $e($t('demos.live_badge')) ?></span></h1>
                <p class="page-lead"><?= $e($t('demos.lead')) ?></p>
            </div>
            <a class="button button--outline" href="/training"><?= $e($t('demos.open_training')) ?></a>
        </header>

        <?php require __DIR__ . '/partials/steam-id-banner.html.php'; ?>

        <section class="overview" aria-labelledby="stats-heading">
            <h2 id="stats-heading" class="visually-hidden"><?= $e($t('demos.stats.heading')) ?></h2>
            <dl class="stats__list">
                <div class="stat">
                    <dt class="stat__label"><?= $e($t('demos.stats.analysed')) ?></dt>
                    <dd class="stat__value"><?= (int) $stats->demosAnalysed ?></dd>
                    <dd class="stat__note"><?= $e($t('demos.stats.analysed_note')) ?></dd>
                </div>
                <div class="stat stat--danger">
                    <dt class="stat__label"><?= $e($t('demos.stats.lost')) ?></dt>
                    <dd class="stat__value"><?= (int) $stats->lostDuels ?></dd>
                    <dd class="stat__note"><?= $e($t('demos.stats.lost_note', ['average' => $stats->duelsPerMatch()])) ?></dd>
                </div>
                <div class="stat stat--accent">
                    <dt class="stat__label"><?= $e($t('demos.stats.trainable')) ?></dt>
                    <dd class="stat__value"><?= (int) $stats->trainableDuels ?></dd>
                    <dd class="stat__note"><?= $e($t('demos.stats.trainable_note', ['percent' => $stats->trainablePercent()])) ?></dd>
                </div>
                <div class="stat stat--issue">
                    <dt class="stat__label"><?= $e($t('demos.stats.top_issue')) ?></dt>
                    <?php $topIssue = $stats->topIssue(); ?>
                    <?php if ($topIssue !== null): ?>
                        <dd class="stat__value stat__value--text"><?= $e($t('issue.' . $topIssue['code']->value)) ?></dd>
                        <dd class="stat__note"><strong class="stat__share"><?= (int) $topIssue['share'] ?>%</strong> <?= $e($t('demos.stats.top_issue_note')) ?></dd>
                    <?php else: ?>
                        <dd class="stat__value stat__value--text"><?= $e($t('demos.stats.top_issue_empty')) ?></dd>
                    <?php endif; ?>
                </div>
            </dl>

            <section class="quick-upload" aria-labelledby="quick-upload-heading">
                <div class="quick-upload__header">
                    <h3 id="quick-upload-heading" class="quick-upload__title"><?= $e($t('demos.quick_upload')) ?></h3>
                    <button class="button button--ghost button--small" type="button"><?= $e($t('demos.sync_folder')) ?></button>
                </div>
                <?php if ($noticeKey !== null): ?>
                    <p class="quick-upload__notice" role="status"><?= $e($t($noticeKey)) ?></p>
                <?php endif; ?>
                <?php $dropzoneClass = 'dropzone--compact'; ?>
                <?php require __DIR__ . '/partials/upload-form.html.php'; ?>
            </section>
        </section>

        <section class="recent" aria-labelledby="recent-heading">
            <div class="recent__header">
                <h2 id="recent-heading" class="recent__title">
                    <?= $e($t('demos.recent')) ?> <span class="count-badge"><?= $e($t('demos.match_count', ['count' => count($demos)])) ?></span>
                </h2>
                <p class="recent__note"><?= $e($t('demos.recent_note')) ?></p>
                <p class="recent__notice" data-demo-notice role="status"></p>

                <form class="filters" method="get" action="/demos">
                    <label class="visually-hidden" for="filter-map"><?= $e($t('common.map')) ?></label>
                    <select class="filters__select" id="filter-map" name="map">
                        <option value="all"<?= $filters['map'] === 'all' ? ' selected' : '' ?>><?= $e($t('demos.filter.all_maps')) ?></option>
                        <?php foreach ($mapNames as $mapName): ?>
                            <option value="<?= $e($mapName) ?>"<?= $mapName === $filters['map'] ? ' selected' : '' ?>><?= $e($mapName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="visually-hidden" for="filter-outcome"><?= $e($t('demos.filter.outcome')) ?></label>
                    <select class="filters__select" id="filter-outcome" name="outcome">
                        <?php foreach ($outcomeOptions as $outcome): ?>
                            <option value="<?= $e($outcome) ?>"<?= $outcome === $filters['outcome'] ? ' selected' : '' ?>><?= $e($t('demos.filter.outcome.' . $outcome)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="button button--ghost button--small" type="submit"><?= $e($t('demos.filter.submit')) ?></button>
                </form>
            </div>
            <table class="table" data-demo-table
                   data-text-ready="<?= $e($t('demos.status.ready')) ?>" data-text-pending="<?= $e($t('demos.status.pending')) ?>"
                   data-text-processing="<?= $e($t('demos.status.processing', ['progress' => '{progress}'])) ?>"
                   data-text-failed-other="<?= $e($t('demos.status.failed.other')) ?>" data-text-failed-other-detail="<?= $e($t('demos.status.failed.other.detail')) ?>"
                   <?php foreach (['invalid_header', 'parse_error', 'unknown_map'] as $code): ?>
                   data-text-failed-<?= $e($code) ?>="<?= $e($t('demos.status.failed.' . $code)) ?>" data-text-failed-<?= $e($code) ?>-detail="<?= $e($t('demos.status.failed.' . $code . '.detail')) ?>"
                   <?php endforeach; ?>
                   data-text-view="<?= $e($t('demos.action.view')) ?>" data-text-parsing="<?= $e($t('demos.action.parsing')) ?>"
                   data-text-done-ready="<?= $e($t('demos.poll.ready')) ?>" data-text-done-failed="<?= $e($t('demos.poll.failed')) ?>"
                   data-text-network="<?= $e($t('demos.poll.network')) ?>" data-text-session-expired="<?= $e($t('upload.error.session_expired')) ?>">
                <thead>
                    <tr>
                        <th scope="col"><?= $e($t('common.map')) ?></th>
                        <th scope="col"><?= $e($t('demos.column.played')) ?></th>
                        <th scope="col"><?= $e($t('demos.column.score')) ?></th>
                        <th scope="col"><?= $e($t('demos.column.lost')) ?></th>
                        <th scope="col"><?= $e($t('common.status')) ?></th>
                        <th scope="col" class="table__cell--action"><?= $e($t('common.action')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($demos === []): ?>
                        <tr>
                            <td class="table__empty" colspan="6"><?= $e($t('demos.empty')) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($demos as $demo): ?>
                        <?php $trackedPlayer = $trackedPlayers[$demo->id] ?? null; ?>
                        <?php $lostDuels = $trackedPlayer === null ? null : ($lostCounts[$demo->id] ?? 0); ?>
                        <?php require __DIR__ . '/partials/demo-row.html.php'; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <template data-demo-row-template>
                <?php $demo = new Demo(0, 0, null, '', DemoStatus::Pending, 0, null, null, new \DateTimeImmutable(), null, null, null, null); ?>
                <?php $trackedPlayer = null; ?>
                <?php $lostDuels = null; ?>
                <?php require __DIR__ . '/partials/demo-row.html.php'; ?>
            </template>
            <p class="recent__footer"><?= $e($t('demos.showing', ['shown' => count($demos), 'total' => (int) $totalDemos])) ?></p>
        </section>
    </main>

<?php require __DIR__ . '/partials/footer.html.php'; ?>
