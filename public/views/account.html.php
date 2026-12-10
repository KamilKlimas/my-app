<?php require __DIR__ . '/partials/header.html.php'; ?>

    <main>
        <section aria-labelledby="account-heading">
            <h1 id="account-heading"><?= $e($t('account.heading')) ?></h1>
            <p><?= $e($t('account.lead')) ?></p>

            <?php if ($noticeKey !== null): ?>
                <p role="status"><?= $e($t($noticeKey)) ?></p>
            <?php endif; ?>

            <p>
                <?= $e($t('account.steam.current')) ?>
                <?php if ($user->steamId !== null): ?>
                    <code><?= $e($user->steamId->value) ?></code>
                <?php else: ?>
                    <?= $e($t('account.steam.none')) ?>
                <?php endif; ?>
            </p>

            <form method="post" action="/account/steam">
                <?php require __DIR__ . '/partials/csrf-field.html.php'; ?>
                <p>
                    <label for="steam-id"><?= $e($t('account.steam.label')) ?></label>
                    <input type="text" id="steam-id" name="steam_id" value="<?= $e($steamInput) ?>"
                           autocomplete="off" spellcheck="false" maxlength="200"
                           aria-describedby="steam-id-help<?= $errorCode !== null ? ' steam-id-error' : '' ?>"
                           <?= $errorCode !== null ? 'aria-invalid="true"' : '' ?>>
                    <small id="steam-id-help"><?= $e($t('account.steam.help')) ?></small>
                    <?php if ($errorCode !== null): ?>
                        <small id="steam-id-error" role="alert"><?= $e($t('register.error.' . $errorCode)) ?></small>
                    <?php endif; ?>
                </p>
                <button type="submit"><?= $e($t('account.steam.submit')) ?></button>
            </form>
        </section>
    </main>

<?php require __DIR__ . '/partials/footer.html.php'; ?>
