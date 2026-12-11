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

$theme = [
    'background' => '#ffffff', 'text' => '#1c1917', 'muted' => '#57534e', 'accent' => '#1c1917', 'buttonText' => '#ffffff',
    'font'       => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
];

try {
    // Colours and font of the shop's theme (Config\ErrorPages), each checked there
    $theme = config('ErrorPages')->theme();
} catch (Throwable) {
    // Today's look.
}

$logo       = '';
$logoWidth  = 160;
$logoHeight = 40;

try {
    // Config\Shop::$logo: a path under public/ or an http(s) address, else the name as text
    $shop = config('Shop');
    $path = trim($shop->logo);

    if ($path !== '' && preg_match('#\A(?:https?://[^\s"<>]+|/?[\w./-]+)\z#', $path) === 1 && ! str_starts_with($path, '//')) {
        $logo       = preg_match('#\Ahttps?://#', $path) === 1 ? $path : base_url(ltrim($path, '/'));
        $logoWidth  = max(16, min(600, $shop->logoWidth));
        $logoHeight = max(16, min(300, $shop->logoHeight));
    }
} catch (Throwable) {
    // No logo.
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
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 2rem 1rem; background: <?= $theme['background']; ?>; color: <?= $theme['text']; ?>; font-family: <?= $theme['font']; ?>; line-height: 1.5; -webkit-font-smoothing: antialiased; }
        main { max-width: 32rem; text-align: center; }
        .brand { margin: 0 0 2rem; font-weight: 600; letter-spacing: .02em; }
        .logo { display: block; width: auto; height: auto; max-width: min(100%, <?= $logoWidth; ?>px); max-height: <?= $logoHeight; ?>px; margin: 0 auto 2rem; }
        .code { margin: 0; font-size: 4rem; font-weight: 600; line-height: 1; color: <?= $theme['muted']; ?>; opacity: .6; }
        h1 { margin: 1rem 0 .5rem; font-size: 1.5rem; font-weight: 600; }
        p { margin: 0; color: <?= $theme['muted']; ?>; }
        a.button { display: inline-block; margin-top: 2rem; padding: .5rem 1rem; border-radius: .25rem; background: <?= $theme['accent']; ?>; color: <?= $theme['buttonText']; ?>; font-weight: 500; text-decoration: none; }
        a.button:hover, a.button:focus { opacity: .85; }
    </style>
</head>
<body>
    <main>
        <?php if ($logo !== ''): ?>
            <img class="logo" src="<?= esc($logo, 'attr'); ?>" alt="<?= esc($shopName, 'attr'); ?>" width="<?= $logoWidth; ?>" height="<?= $logoHeight; ?>">
        <?php elseif ($shopName !== ''): ?>
            <p class="brand"><?= esc($shopName); ?></p>
        <?php endif; ?>
        <p class="code"><?= esc((string) $statusCode); ?></p>
        <h1><?= esc($statusTitle); ?></h1>
        <p><?= nl2br(esc($statusMessage)); ?></p>
        <a class="button" href="<?= esc($homeUrl); ?>"><?= esc(lang('ErrorPages.backHome')); ?></a>
    </main>
</body>
</html>
