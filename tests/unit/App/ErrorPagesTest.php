<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\ErrorPages;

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
