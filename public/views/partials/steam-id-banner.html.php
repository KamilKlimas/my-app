<?php if ($user !== null && $user->steamId === null): ?>
    <aside class="banner" aria-labelledby="steam-id-banner-title">
        <h2 id="steam-id-banner-title" class="banner__title"><?= $e($t('banner.steam_id.title')) ?></h2>
        <p class="banner__text"><?= $e($t('banner.steam_id.text')) ?></p>
        <a class="button button--small" href="/account"><?= $e($t('banner.steam_id.link')) ?></a>
    </aside>
<?php endif; ?>
