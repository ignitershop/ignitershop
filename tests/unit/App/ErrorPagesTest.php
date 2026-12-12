<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use Closure;
use CodeIgniter\Config\Factories;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\ErrorPages;
use RuntimeException;

/**
 * The branded error views, rendered the way the exception handler does:
 * a plain include with the handler's variables.
 *
 * @internal
 */
final class ErrorPagesTest extends CIUnitTestCase
{
    private int $queries = 0;

    /**
     * @var (Closure(): void)|null
     */
    private ?Closure $countQueries = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->countQueries = function (): void {
            $this->queries++;
        };
        Events::on('DBQuery', $this->countQueries);
    }

    protected function tearDown(): void
    {
        if ($this->countQueries instanceof Closure) {
            Events::removeListener('DBQuery', $this->countQueries);
        }

        parent::tearDown();
    }

    public function testNotFoundPageIsStandaloneAndLinksHome(): void
    {
        $html = self::render('error_404', ['message' => 'Controller or its method is not found.', 'code' => 404]);

        $this->assertStringContainsString('<!doctype html>', $html);
        $this->assertStringContainsString('404', $html);
        $this->assertStringContainsString(esc(lang('ErrorPages.notFoundTitle')), $html);
        $this->assertStringContainsString('href="' . site_url('/') . '"', $html);
        $this->assertStringContainsString(esc(lang('ErrorPages.backHome')), $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex">', $html);
        $this->assertStringNotContainsString('<link rel="stylesheet"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(0, $this->queries);
    }

    public function testProductionPageHidesTheErrorAndUsesTheStatusCode(): void
    {
        $html = self::render('production', [
            'message' => 'SQLSTATE[HY000] secret detail',
            'code'    => 503,
            'title'   => 'CodeIgniter\Database\Exceptions\DatabaseException',
        ]);

        $this->assertStringContainsString('503', $html);
        $this->assertStringContainsString(esc(lang('ErrorPages.errorTitle')), $html);
        $this->assertStringContainsString(esc(lang('ErrorPages.errorMessage')), $html);
        $this->assertStringContainsString('href="' . site_url('/') . '"', $html);
        $this->assertStringNotContainsString('secret detail', $html);
        $this->assertStringNotContainsString('DatabaseException', $html);
        $this->assertSame(0, $this->queries);
    }

    public function testProductionPageFallsBackTo500(): void
    {
        $this->assertStringContainsString('>500<', self::render('production', ['code' => 0]));
    }

    public function testInvalidThemeValuesFallBackToTheDefaults(): void
    {
        $config                  = new ErrorPages();
        $config->backgroundColor = 'red; } body { display: none';
        $config->accentColor     = '#b45309';
        $config->font            = 'Georgia, "x"; }';

        $theme = $config->theme();

        $this->assertSame(ErrorPages::DEFAULTS['background'], $theme['background']);
        $this->assertSame('#b45309', $theme['accent']);
        $this->assertSame(ErrorPages::DEFAULTS['font'], $theme['font']);

        $config->font = "Georgia, 'Times New Roman', serif";
        $this->assertSame("Georgia, 'Times New Roman', serif", $config->theme()['font']);
    }

    public function testThePageUsesTheConfiguredColoursAndNeverAnInvalidOne(): void
    {
        $config = config(ErrorPages::class);
        $before = [$config->backgroundColor, $config->accentColor];

        $config->backgroundColor = '#faf5ee';
        $config->accentColor     = 'url(javascript:x)';

        try {
            $html = self::render('error_404', ['message' => 'x', 'code' => 404]);
        } finally {
            [$config->backgroundColor, $config->accentColor] = $before;
        }

        $this->assertStringContainsString('background: #faf5ee;', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringContainsString('background: ' . ErrorPages::DEFAULTS['accent'] . ';', $html);
    }

    public function testOnlyAPictureUnderPublicIsAccepted(): void
    {
        foreach (['javascript:alert(1)', 'data:image/svg+xml,x', '//evil.example/a.png', 'https://evil.example/a.png', '../secret.png', 'a/../b.png', 'a".png', "a'.png", 'logo.php', 'logo', ''] as $bad) {
            $this->assertSame('', ErrorPages::logoPath($bad), $bad);
        }

        $this->assertSame('assets/brand/logo.svg', ErrorPages::logoPath('/assets/brand/logo.svg'));
        $this->assertSame('logo.PNG', ErrorPages::logoPath('logo.PNG'));
    }

    public function testDoubleQuotedFontNamesAreAllowedButNothingThatBreaksOut(): void
    {
        $config       = new ErrorPages();
        $config->font = '"Segoe UI", Roboto, sans-serif';
        $this->assertSame('"Segoe UI", Roboto, sans-serif', $config->theme()['font']);

        foreach (['a; color: red', 'a } b', 'url(x)', 'a: b', 'a\\b', '<b>', '"a<b"'] as $bad) {
            $config->font = $bad;
            $this->assertSame(ErrorPages::DEFAULTS['font'], $config->theme()['font'], $bad);
        }
    }

    public function testThePageShowsTheCachedLogoOfSettings(): void
    {
        cache()->save('shop_logo', 'assets/brand/shop.svg', 60);

        try {
            $html = self::render('error_404', ['message' => 'x', 'code' => 404]);
        } finally {
            cache()->delete('shop_logo');
        }

        $this->assertStringContainsString('<img class="logo" src="' . esc(base_url('assets/brand/shop.svg'), 'attr') . '"', $html);
    }

    public function testWebFontsAreWrittenAsFontFacesAndInvalidOnesAreSkipped(): void
    {
        $config        = new ErrorPages();
        $config->fonts = [
            ['family' => 'PT Serif', 'weight' => 400, 'style' => 'normal', 'url' => '/assets/fonts/pt-serif-400.woff2'],
            ['family' => 'Display', 'weight' => 'bold', 'style' => 'italic', 'url' => 'assets/fonts/display.woff'],
            ['family' => 'Bad"; } body { x', 'url' => 'a.woff2'],
            ['family' => 'Evil', 'url' => 'https://evil.example/a.woff2'],
            ['family' => 'Evil', 'url' => '//evil.example/a.woff2'],
            ['family' => 'Break', 'url' => 'a.woff2") ; x'],
            ['family' => 'Break', 'url' => "a.woff2\nbody{x:y}"],
            ['family' => 'Array', 'weight' => [400], 'url' => 'a.woff2'],
            ['family' => 'Up', 'url' => 'a/../b.woff2'],
            ['family' => 'Php', 'url' => 'font.php'],
            ['family' => 'Weight', 'weight' => '400; x', 'url' => 'a.woff2'],
            ['family' => 'Style', 'style' => 'oblique', 'url' => 'a.woff2'],
            ['family' => 'NoUrl'],
        ];

        $faces = $config->theme()['fontFaces'];

        $this->assertSame([
            ['family' => 'PT Serif', 'weight' => '400', 'style' => 'normal', 'url' => 'assets/fonts/pt-serif-400.woff2'],
            ['family' => 'Display', 'weight' => 'bold', 'style' => 'italic', 'url' => 'assets/fonts/display.woff'],
        ], array_slice($faces, 0, 2));
        $this->assertCount(2, $faces);
    }

    public function testAPartialOrThrowingThemeStillRendersThePage(): void
    {
        $config = config(ErrorPages::class);
        $name   = 'ErrorPages';

        $partial = new class () extends ErrorPages {
            public function theme(): array
            {
                // An older override that knows only the six original keys
                // @phpstan-ignore return.type
                return [
                    'background' => '#faf5ee', 'text' => '#1c1917', 'muted' => '#57534e', 'accent' => '#1c1917', 'buttonText' => '#ffffff', 'font' => 'Georgia, serif',
                ];
            }
        };
        $throwing = new class () extends ErrorPages {
            public function theme(): array
            {
                throw new RuntimeException('broken');
            }
        };

        foreach ([$partial, $throwing] as $i => $override) {
            Factories::injectMock('config', $name, $override);

            $html = self::render('error_404', ['message' => 'x', 'code' => 404]);

            $this->assertStringContainsString('</html>', $html);
            $this->assertStringContainsString('border-radius: .25rem;', $html);
            $this->assertStringContainsString($i === 0 ? 'background: #faf5ee;' : 'background: #ffffff;', $html);
            $this->assertStringNotContainsString('@font-face', $html);
        }

        Factories::reset('config');
        $this->assertSame($config::class, config(ErrorPages::class)::class);
    }

    public function testADisplayHeadingFontDoesNotGetAFakedBold(): void
    {
        $config = config(ErrorPages::class);
        $before = $config->headingFont;

        $config->headingFont = 'Bungee, sans-serif';

        try {
            $html = self::render('error_404', ['message' => 'x', 'code' => 404]);
        } finally {
            $config->headingFont = $before;
        }

        $this->assertStringContainsString('font-size: 1.5rem; font-weight: 400;', $html);
        $this->assertStringContainsString('font-size: 4rem; font-weight: 400;', $html);
        $this->assertStringContainsString('font-size: 1.5rem; font-weight: 600;', self::render('error_404', ['message' => 'x', 'code' => 404]));
    }

    public function testThePageUsesTheShopsFontsHeadingCardAndButton(): void
    {
        $config = config(ErrorPages::class);
        $before = [$config->fonts, $config->headingFont, $config->headingCase, $config->cardColor, $config->borderColor, $config->buttonRadius, $config->buttonShadowColor];

        $config->fonts             = [['family' => 'PT Serif', 'weight' => 400, 'url' => 'assets/fonts/pt-serif.woff2']];
        $config->headingFont       = '"Bungee", Impact, sans-serif';
        $config->headingCase       = 'uppercase';
        $config->cardColor         = '#fffdf8';
        $config->borderColor       = '#1c1917';
        $config->buttonRadius      = '0';
        $config->buttonShadowColor = '#b45309';

        try {
            $html = self::render('error_404', ['message' => 'x', 'code' => 404]);
        } finally {
            [$config->fonts, $config->headingFont, $config->headingCase, $config->cardColor, $config->borderColor, $config->buttonRadius, $config->buttonShadowColor] = $before;
        }

        $this->assertStringContainsString('@font-face { font-family: "PT Serif"; font-weight: 400; font-style: normal; font-display: swap; src: url("' . rtrim((string) parse_url(base_url('/'), PHP_URL_PATH), '/') . '/assets/fonts/pt-serif.woff2"); }', $html);
        $this->assertStringContainsString('font-family: "Bungee", Impact, sans-serif; text-transform: uppercase;', $html);
        $this->assertStringContainsString('background: #fffdf8; border: 1px solid #1c1917;', $html);
        $this->assertStringContainsString('border-radius: 0; box-shadow: 4px 4px 0 #b45309;', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(0, $this->queries);
    }

    public function testWithoutThemeValuesThePageHasNoCardNoFontsAndNoShadow(): void
    {
        $html = self::render('error_404', ['message' => 'x', 'code' => 404]);

        $this->assertStringNotContainsString('@font-face', $html);
        $this->assertStringNotContainsString('border: 1px solid', $html);
        $this->assertStringContainsString('border-radius: .25rem; background:', $html);
        $this->assertStringContainsString('text-transform: none;', $html);
    }

    public function testInvalidCardButtonAndHeadingValuesFallBack(): void
    {
        $config                    = new ErrorPages();
        $config->cardColor         = 'red';
        $config->borderColor       = 'x; }';
        $config->buttonRadius      = '1px; } body { display: none';
        $config->buttonShadowColor = 'url(x)';
        $config->headingCase       = 'url(x)';
        $config->headingFont       = 'a; b';

        $theme = $config->theme();

        $this->assertSame('', $theme['card']);
        $this->assertSame(ErrorPages::DEFAULTS['border'], $theme['border']);
        $this->assertSame(ErrorPages::DEFAULTS['radius'], $theme['radius']);
        $this->assertSame('', $theme['shadow']);
        $this->assertSame('none', $theme['headingCase']);
        $this->assertSame('', $theme['headingFont']);

        foreach (['0', '4px', '.5rem', '0.5em'] as $ok) {
            $config->buttonRadius = $ok;
            $this->assertSame($ok, $config->theme()['radius'], $ok);
        }
    }

    public function testTheStatusCodeIsDrawnInTheMutedColourAsIsAndKeepsContrast(): void
    {
        $html = self::render('error_404', ['message' => 'x', 'code' => 404]);

        $this->assertMatchesRegularExpression('/\.code \{[^}]*color: ' . preg_quote(ErrorPages::DEFAULTS['muted'], '/') . ';/', $html);
        $this->assertDoesNotMatchRegularExpression('/\.code \{[^}]*opacity/', $html);
        $this->assertStringContainsString('<p class="code" aria-hidden="true">404</p>', $html);

        // Large text needs 3:1 (WCAG 2.2 AA); the default muted colour clears even 4.5:1 for the message
        $this->assertGreaterThanOrEqual(4.5, self::contrast(ErrorPages::DEFAULTS['muted'], ErrorPages::DEFAULTS['background']));
        // A themed card (muted #6e5a48 on #fffbf5, as in the report of #104)
        $this->assertGreaterThanOrEqual(3.0, self::contrast('#6e5a48', '#fffbf5'));
    }

    /**
     * WCAG contrast ratio of two #rgb or #rrggbb colours.
     */
    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $hex = ltrim($hex, '#');

            if (strlen($hex) === 3) {
                $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            }

            $sum = 0.0;

            foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
                $c = hexdec(substr($hex, $i * 2, 2)) / 255;
                $sum += $weight * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
            }

            return $sum;
        };

        $l1 = $luminance($a);
        $l2 = $luminance($b);

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private static function render(string $view, array $vars): string
    {
        return (static function (string $file, array $vars): string {
            extract($vars, EXTR_SKIP);
            ob_start();

            include $file;

            return (string) ob_get_clean();
        })(dirname(__DIR__, 3) . '/src/Core/Views/errors/html/' . $view . '.php', $vars);
    }
}
