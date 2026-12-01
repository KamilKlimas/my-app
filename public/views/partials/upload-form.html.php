<?php
// The one home of the demo upload form. Pages pick the look with $dropzoneClass (e.g. dropzone--compact).
$dropzoneClass = $dropzoneClass ?? '';
$uploadErrorCode = $uploadErrorCode ?? null;
$uploadLimits = $uploadLimits ?? [];
$uploadErrorCodes = $uploadErrorCodes ?? [];
// Texts for the script (public/js/demo-upload.js); it picks one by code and never builds text itself.
$scriptErrorCodes = [...$uploadErrorCodes, 'network', 'unexpected', 'session_expired'];
?>
<form class="dropzone <?= $e($dropzoneClass) ?>" method="post" action="/demos" enctype="multipart/form-data"
      data-demo-upload data-max-bytes="<?= (int) ($uploadLimits['maxBytes'] ?? 0) ?>"
      data-text-sending="<?= $e($t('upload.sending')) ?>" data-text-queued="<?= $e($t('demos.uploaded')) ?>"
      <?php foreach ($scriptErrorCodes as $code): ?>
      data-error-<?= $e($code) ?>="<?= $e($t('upload.error.' . $code, $uploadLimits)) ?>"
      <?php endforeach; ?>>
    <?php require __DIR__ . '/csrf-field.html.php'; ?>
    <?php /* width/height/fill/stroke as attributes too: without the stylesheet (e.g. a stale cache) the icon stays small and outlined. */ ?>
    <svg class="dropzone__icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor"
         stroke-width="1.75" aria-hidden="true" focusable="false">
        <path d="M7 18a4.5 4.5 0 0 1-.6-8.96A6 6 0 0 1 18 8.5a4 4 0 0 1-.5 8.5" />
        <path d="M12 21v-9m-3.5 3.5L12 12l3.5 3.5" />
    </svg>
    <label class="dropzone__label" for="demo-file"><?= $e($t('upload.label')) ?></label>
    <input class="dropzone__input" type="file" id="demo-file" name="demo" accept=".dem" required
           <?= $uploadErrorCode !== null ? 'aria-invalid="true" aria-describedby="demo-file-error" autofocus' : '' ?>>
    <?php if ($uploadErrorCode !== null): ?>
        <small id="demo-file-error" class="dropzone__error" role="alert"><?= $e($t('upload.error.' . $uploadErrorCode, $uploadLimits)) ?></small>
    <?php endif; ?>
    <p class="dropzone__hint"><?= $e($t('upload.hint', $uploadLimits)) ?></p>
    <p class="dropzone__message" id="demo-upload-message" data-upload-message role="status" tabindex="-1"></p>
    <button class="button" type="submit"><?= $e($t('upload.submit')) ?></button>
</form>
