<?php
use App\Model\DemoStatus;

// Expects $demo (App\Model\Demo), $trackedPlayer (?App\Model\DemoPlayer) and $lostDuels (?int); also cloned by public/js/demo-status.js from a <template> with a placeholder demo.
?>
    <?php $status = $demo->status; ?>
    <?php $statusName = $status->value; ?>
    <tr class="table__row table__row--<?= $e($statusName) ?>" data-demo-id="<?= (int) $demo->id ?>" data-demo-status="<?= $e($statusName) ?>">
        <th scope="row">
            <code class="map-name map-name--<?= $e($statusName) ?>" data-cell="map"><?= $demo->mapName !== null ? $e($demo->mapName) : '&mdash;' ?></code>
        </th>
        <td data-label="<?= $e($t('demos.column.played')) ?>">
            <?php if ($demo->playedAt !== null): ?>
                <time datetime="<?= $e($demo->playedAt->format(DATE_ATOM)) ?>">
                    <?= $e($t('common.date_time', ['at' => $demo->playedAt])) ?>
                </time>
            <?php else: ?>
                &mdash;
            <?php endif; ?>
        </td>
        <td data-label="<?= $e($t('demos.column.score')) ?>"><?= $trackedPlayer !== null ? $e($t('common.score', ['own' => $trackedPlayer->scoreOwn, 'enemy' => $trackedPlayer->scoreEnemy])) : '&mdash;' ?></td>
        <td class="table__lost" data-label="<?= $e($t('demos.column.lost')) ?>"><?= $lostDuels !== null ? (int) $lostDuels : '&mdash;' ?></td>
        <td data-label="<?= $e($t('common.status')) ?>" data-cell="status">
            <?php if ($status === DemoStatus::Ready): ?>
                <strong class="status status--ready"><?= $e($t('demos.status.ready')) ?></strong>
            <?php elseif ($status === DemoStatus::Pending): ?>
                <strong class="status status--processing"><?= $e($t('demos.status.pending')) ?></strong>
            <?php elseif ($status === DemoStatus::Processing): ?>
                <strong class="status status--processing"><?= $e($t('demos.status.processing', ['progress' => (int) $demo->progress])) ?></strong>
                <progress class="progress progress--inline" value="<?= (int) $demo->progress ?>" max="100">
                    <?= (int) $demo->progress ?>%
                </progress>
            <?php else: ?>
                <strong class="status status--failed"><?= $e($t('demos.status.failed.' . $demo->errorCode)) ?></strong>
                <small class="table__detail"><?= $e($t('demos.status.failed.' . $demo->errorCode . '.detail')) ?></small>
            <?php endif; ?>
        </td>
        <td class="table__cell--action" data-cell="action">
            <?php if ($status === DemoStatus::Ready): ?>
                <a class="table__action" href="/demos/<?= (int) $demo->id ?>"><?= $e($t('demos.action.view')) ?></a>
            <?php elseif ($status === DemoStatus::Pending || $status === DemoStatus::Processing): ?>
                <em class="table__action table__action--muted"><?= $e($t('demos.action.parsing')) ?></em>
            <?php else: ?>
                <form method="post" action="/demos/<?= (int) $demo->id ?>/delete">
                    <?php require __DIR__ . '/csrf-field.html.php'; ?>
                    <button type="submit" class="table__action table__action--danger"><?= $e($t('demos.action.remove')) ?></button>
                </form>
            <?php endif; ?>
        </td>
    </tr>
