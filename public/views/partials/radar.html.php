<?php
// Expects $radarLabel (the canvas's accessible name). The page wraps it in an element with data-radar; public/js/radar.js draws it
// and shows the level buttons only for a map with a lower level (D10).
?>
<div class="radar__levels" role="group" aria-label="<?= $e($t('radar.levels')) ?>" data-radar-levels hidden>
    <button type="button" class="button button--small button--outline radar__level" data-level="0" aria-pressed="true"><?= $e($t('radar.level.upper')) ?></button>
    <button type="button" class="button button--small button--outline radar__level" data-level="1" aria-pressed="false"><?= $e($t('radar.level.lower')) ?></button>
</div>
<canvas class="radar__canvas" role="img" aria-label="<?= $e($radarLabel) ?>" data-radar-canvas><?= $e($t('radar.fallback')) ?></canvas>
<p class="radar__status" role="status" tabindex="-1" data-radar-status
   data-text-loading="<?= $e($t('radar.loading')) ?>"
   data-text-no-image="<?= $e($t('radar.no_image')) ?>"
   data-text-not-found="<?= $e($t('radar.error.not_found')) ?>"
   data-text-network="<?= $e($t('radar.error.network')) ?>"
   data-text-unexpected="<?= $e($t('radar.error.unexpected')) ?>"
   data-text-session-expired="<?= $e($t('upload.error.session_expired')) ?>"></p>
