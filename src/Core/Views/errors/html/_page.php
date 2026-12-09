<?php

declare(strict_types=1);

/**
 * Shared branded error page (404 and the production 500).
 *
 * The exception handler includes these views as plain PHP, so there are
 * no layouts or sections. The page uses nothing that may be what failed:
 * no database, no session, no asset bundles. The CSS is inline.
 *
 * @var int|string $statusCode
 * @var string     $statusTitle
 * @var string     $statusMessage
 */
$locale = 'en';

try {
    $locale = config('App')->defaultLocale;
    $locale = service('request')->getLocale();
} catch (Throwable) {
    // The default locale, else English.
}

$homeUrl  = '/';
$shopName = '';

try {
    // No database here, it may be what failed: the name Settings › Shop
    // keeps in the cache (IgniterShop\Shop\Services\ShopSettings), else the
    // config default
    $cached   = cache('shop_name');
    $shopName = is_string($cached) && $cached !== '' ? $cached : (string) config('Shop')->name;
} catch (Throwable) {
    // No name in the header.
}

try {
    $homeUrl = site_url('/');
} catch (Throwable) {
    // The web root.
}
?>
<!doctype html>
<html lang="<?= esc($locale); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= esc($shopName === '' ? $statusTitle : $statusTitle . ' · ' . $shopName); ?></title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 2rem 1rem; background: #fff; color: #1c1917; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; line-height: 1.5; -webkit-font-smoothing: antialiased; }
        main { max-width: 32rem; text-align: center; }
        .brand { margin: 0 0 2rem; font-weight: 600; letter-spacing: .02em; }
        .code { margin: 0; font-size: 4rem; font-weight: 600; line-height: 1; color: #a8a29e; }
        h1 { margin: 1rem 0 .5rem; font-size: 1.5rem; font-weight: 600; }
        p { margin: 0; color: #57534e; }
        a.button { display: inline-block; margin-top: 2rem; padding: .5rem 1rem; border-radius: .25rem; background: #1c1917; color: #fff; font-weight: 500; text-decoration: none; }
        a.button:hover, a.button:focus { background: #44403c; }
    </style>
</head>
<body>
    <main>
        <?php if ($shopName !== ''): ?>
            <p class="brand"><?= esc($shopName); ?></p>
        <?php endif; ?>
        <p class="code"><?= esc((string) $statusCode); ?></p>
        <h1><?= esc($statusTitle); ?></h1>
        <p><?= nl2br(esc($statusMessage)); ?></p>
        <a class="button" href="<?= esc($homeUrl); ?>"><?= esc(lang('ErrorPages.backHome')); ?></a>
    </main>
</body>
</html>
