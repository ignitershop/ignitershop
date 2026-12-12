<?php

declare(strict_types=1);

/**
 * Shared branded error page (404 and the production 500).
 *
 * The exception handler includes these views as plain PHP, so there are
 * no layouts or sections. The page uses nothing that may be what failed:
 * no database, no session, no asset bundles. The CSS is inline: that works
 * because CodeIgniter's exception handler echoes this view without sending
 * the Content-Security-Policy header (a stylesheet link would need the
 * policy's say).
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

// The defaults mirror IgniterShop\Core\Config\ErrorPages::DEFAULTS, for when the config cannot be read
$theme = [
    'background' => '#ffffff', 'text' => '#1c1917', 'muted' => '#57534e', 'accent' => '#1c1917', 'buttonText' => '#ffffff',
    'font'       => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
    'headingFont' => '', 'headingCase' => 'none', 'card' => '', 'border' => '#e7e5e4', 'radius' => '.25rem', 'shadow' => '',
    'fontFaces'   => [],
];

try {
    // Colours and font of the shop's theme (Config\ErrorPages), each checked there
    // (an override of theme() that lacks a newer key keeps the default of that key)
    $theme = array_replace($theme, config('ErrorPages')->theme());
} catch (Throwable) {
    // Today's look.
}

$logo       = '';
$logoWidth  = 160;
$logoHeight = 40;

try {
    // The logo of Settings › Shop, cached next to the name (no database here), else Config\Shop::$logo;
    // only a picture under public/ (the rule of Settings › Shop), else the name as text
    $shop   = config('Shop');
    $cached = cache('shop_logo');
    $path   = IgniterShop\Core\Config\ErrorPages::logoPath(is_string($cached) ? $cached : (string) $shop->logo);

    if ($path !== '') {
        $logo       = base_url($path);
        $logoWidth  = max(16, min(600, $shop->logoWidth));
        $logoHeight = max(16, min(300, $shop->logoHeight));
    }
} catch (Throwable) {
    // No logo.
}

$headingFont = $theme['headingFont'] !== '' ? $theme['headingFont'] : $theme['font'];
$fontBase    = '/';
// A display font usually has one weight, which the browser would fake in bold
$headingWeight = $theme['headingFont'] !== '' ? 400 : 600;

try {
    // Web fonts are the shop's own static files; the stack falls back when one is missing
    // the path of the site only, so a font is always from this origin; it goes into the style block as it is
    $basePath = rtrim((string) parse_url(base_url('/'), PHP_URL_PATH), '/') . '/';
    $fontBase = preg_match('~\A[\w/.-]+\z~', $basePath) === 1 ? $basePath : '/';
} catch (Throwable) {
    // The web root.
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
<?php foreach ($theme['fontFaces'] as $face): ?>
        @font-face { font-family: "<?= $face['family']; ?>"; font-weight: <?= $face['weight']; ?>; font-style: <?= $face['style']; ?>; font-display: swap; src: url("<?= $fontBase . $face['url']; ?>"); }
<?php endforeach; ?>
        main { max-width: 32rem; text-align: center; }
        <?php if ($theme['card'] !== ''): ?>main { width: 100%; }
        .card { padding: 2rem 1.5rem; border-radius: <?= $theme['radius']; ?>; background: <?= $theme['card']; ?>; border: 1px solid <?= $theme['border']; ?>; }
        <?php endif; ?>
        .brand { margin: 0 0 2rem; font-weight: 600; letter-spacing: .02em; }
        .logo { display: block; width: auto; height: auto; max-width: min(100%, <?= $logoWidth; ?>px); max-height: min(<?= $logoHeight; ?>px, 3rem); margin: 0 auto 2rem; }
        @media (min-width: 40rem) { .logo { max-height: min(<?= $logoHeight; ?>px, 4rem); } }
        .code { margin: 0; font-size: 4rem; font-weight: <?= $headingWeight; ?>; line-height: 1; color: <?= $theme['muted']; ?>; font-family: <?= $headingFont; ?>; text-transform: <?= $theme['headingCase']; ?>; }
        h1 { margin: 1rem 0 .5rem; font-size: 1.5rem; font-weight: <?= $headingWeight; ?>; font-family: <?= $headingFont; ?>; text-transform: <?= $theme['headingCase']; ?>; }
        p { margin: 0; color: <?= $theme['muted']; ?>; }
        a.button { display: inline-block; margin-top: 2rem; padding: .5rem 1rem; border-radius: <?= $theme['radius']; ?>;<?= $theme['shadow'] !== '' ? ' box-shadow: 4px 4px 0 ' . $theme['shadow'] . ';' : ''; ?> background: <?= $theme['accent']; ?>; color: <?= $theme['buttonText']; ?>; font-weight: 500; text-decoration: none; }
        a.button:hover, a.button:focus { box-shadow: <?= $theme['shadow'] !== '' ? '4px 4px 0 ' . $theme['shadow'] . ', ' : ''; ?>inset 0 0 0 999px rgba(0, 0, 0, .18); }
    </style>
</head>
<body>
    <main>
        <?php if ($logo !== ''): ?>
            <img class="logo" src="<?= esc($logo, 'attr'); ?>" alt="<?= esc($shopName, 'attr'); ?>" width="<?= $logoWidth; ?>" height="<?= $logoHeight; ?>">
        <?php elseif ($shopName !== ''): ?>
            <p class="brand"><?= esc($shopName); ?></p>
        <?php endif; ?>
        <div class="card">
            <p class="code" aria-hidden="true"><?= esc((string) $statusCode); ?></p>
            <h1><?= esc($statusTitle); ?></h1>
            <p><?= nl2br(esc($statusMessage)); ?></p>
            <a class="button" href="<?= esc($homeUrl); ?>"><?= esc(lang('ErrorPages.backHome')); ?></a>
        </div>
    </main>
</body>
</html>
