<?php

declare(strict_types=1);

namespace Tests\Database\Mail;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * @internal
 */
final class EmailFrameTest extends DatabaseTestCase
{
    public function testFramesTheContentWithTheShopNameAndAButton(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');

        $html = view('IgniterShop\Mail\Views\Email\frame', [
            'subject' => 'Objednávka <1>',
            'locale'  => Locales::default(),
            'content' => '<p>Ďakujeme</p>',
            'action'  => ['url' => 'https://example.com/o/1?a=1&b=2', 'label' => 'Zobraziť'],
            'footer'  => 'Pätička & <info>',
            'brand'   => null, 'footerHtml' => null, 'width' => null,
        ], ['saveData' => false]);

        $this->assertStringContainsString('<html lang="' . Locales::default() . '">', $html);
        $this->assertStringContainsString('<title>Objednávka &lt;1&gt;</title>', $html);
        $this->assertMatchesRegularExpression('#data-mail-brand>Demo Shop</td>#', $html);
        $this->assertStringContainsString('<p>Ďakujeme</p>', $html);
        $this->assertStringContainsString('bgcolor="' . config(Mail::class)->accentColor() . '"', $html);
        $this->assertStringContainsString('href="' . esc('https://example.com/o/1?a=1&b=2', 'attr') . '"', $html);
        $this->assertStringContainsString('Pätička &amp; &lt;info&gt;', $html);
        $this->assertStringContainsString('max-width: 600px', $html);
    }

    public function testALinkActionAndNoFooter(): void
    {
        $html = view('IgniterShop\Mail\Views\Email\frame', [
            'subject' => 'Nová objednávka',
            'content' => '<p>Text</p>',
            'action'  => ['url' => 'https://example.com/admin/orders/1', 'label' => 'Otvoriť', 'style' => 'link'],
            'brand'   => 'Ján Demo - DEMO',
            'width'   => 480,
            'locale'  => null, 'footer' => null, 'footerHtml' => null,
        ], ['saveData' => false]);

        $this->assertStringNotContainsString('bgcolor=', $html);
        $this->assertStringContainsString('font-weight: bold;">Otvoriť</a>', $html);
        $this->assertStringContainsString('data-mail-brand>Ján Demo - DEMO</td>', $html);
        $this->assertStringNotContainsString('data-mail-footer', $html);
        $this->assertStringContainsString('max-width: 480px', $html);
    }

    public function testNothingLeaksFromTheEmailBefore(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');
        $frame = static fn (array $data): string => view('IgniterShop\Mail\Views\Email\frame', [
            'subject' => 'S', 'locale' => null, 'brand' => null, 'content' => '<p>C</p>',
            'action'  => null, 'footer' => null, 'footerHtml' => null, 'width' => null, ...$data,
        ], ['saveData' => false]);

        // A seller e-mail first, as a queue worker would send it
        view('IgniterShop\Mail\Views\Email\_seller', ['seller' => ['companyName' => 'Ján Demo - DEMO']]);
        $frame(['brand' => 'Ján Demo - DEMO', 'footer' => 'Pätička A', 'action' => ['url' => 'https://example.com/a', 'label' => 'A']]);

        $html = $frame([]);

        $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $html);
        $this->assertStringNotContainsString('Pätička A', $html);
        $this->assertStringNotContainsString('https://example.com/a', $html);
    }

    public function testWithNoSettingsTheFrameKeepsItsLook(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');
        $html = $this->frame(['action' => ['url' => 'https://example.com/a', 'label' => 'A'], 'footer' => 'F']);

        foreach ([
            'background-color: #f5f5f4;',
            'padding-bottom: 24px; font-family: Helvetica, Arial, sans-serif; font-size: 18px; font-weight: bold; color: #1c1917;" data-mail-brand>Demo Shop</td>',
            'background-color: #ffffff; border: 1px solid #e7e5e4; border-radius: 12px; font-family: Helvetica, Arial, sans-serif; font-size: 15px; line-height: 24px; color: #1c1917;',
            'bgcolor="#1c1917"',
            'font-weight: bold; color: #ffffff; text-decoration: none;',
            'line-height: 18px; color: #78716c;" data-mail-footer>',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $html);
        }
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('border-top', $html);
    }

    public function testALogoReplacesTheNameInTheHeader(): void
    {
        service('settings')->set('Shop.name', 'Demo "Shop"');

        $html = $this->withConfig(['emailLogo' => 'https://example.com/mail-logo.png', 'emailLogoWidth' => 120], fn (): string => $this->frame([]));

        $this->assertStringContainsString('data-mail-brand><img src="https&#x3A;&#x2F;&#x2F;example.com&#x2F;mail-logo.png" alt="Demo&#x20;&quot;Shop&quot;" width="120"', $html);
        $this->assertStringNotContainsString('data-mail-brand>Demo', $html);
    }

    public function testALogoPathOnThisSiteBecomesAbsolute(): void
    {
        $logo = $this->withConfig(['emailLogo' => '/img/mail.png'], static fn (): string => config(Mail::class)->emailTheme()['logo']);

        $this->assertSame(base_url('img/mail.png'), $logo);
        $this->assertMatchesRegularExpression('#\Ahttps?://#', $logo);
    }

    public function testAnUnsafeLogoIsIgnored(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');

        foreach (['javascript:alert(1)', 'data:image/png;base64,AAAA', '//evil.example/x.png', 'https://example.com/a b.png', 'ftp://example.com/a.png'] as $logo) {
            $html = $this->withConfig(['emailLogo' => $logo], fn (): string => $this->frame([]));

            $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $html, $logo);
            $this->assertStringNotContainsString('<img', $html, $logo);
        }
    }

    public function testTheLogoShowsWhateverTheBrandPassedIs(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');

        $html = $this->withConfig(['emailLogo' => 'https://example.com/mail-logo.png'], fn (): string => $this->frame(['brand' => 'Jan Demo - DEMO']));

        $this->assertStringContainsString('data-mail-brand><img', $html);
        $this->assertStringContainsString('alt="Demo&#x20;Shop"', $html);
        $this->assertStringNotContainsString('Jan Demo', $html);
    }

    public function testTheLogoIsNarrowerThanTheCardAndShowsWithoutAShopName(): void
    {
        service('settings')->set('Shop.name', '');

        $html = $this->withConfig(['emailLogo' => 'https://example.com/mail-logo.png', 'emailLogoWidth' => 560], fn (): string => $this->frame(['width' => 480]));

        $this->assertStringContainsString('data-mail-brand><img', $html);
        $this->assertStringContainsString('width="480"', $html);
        $this->assertStringContainsString('width: 480px;', $html);
    }

    public function testContentBoxesUseTheMailFont(): void
    {
        $order = view('IgniterShop\\Orders\\Views\\Email\\_payment_instructions', [
            'instructions' => ['message' => 'Pay', 'rows' => [['key' => 'iban', 'label' => 'IBAN', 'value' => 'XX00', 'copy' => null]], 'qr' => null], 'qrImageSrc' => null,
        ], ['saveData' => false]);
        $this->assertStringContainsString('font-family: Helvetica, Arial, sans-serif;', $order);

        $themed = $this->withConfig(['emailFont' => 'Verdana, sans-serif'], static fn (): string => view('IgniterShop\\Orders\\Views\\Email\\_payment_instructions', [
            'instructions' => ['message' => 'Pay', 'rows' => [['key' => 'iban', 'label' => 'IBAN', 'value' => 'XX00', 'copy' => null]], 'qr' => null], 'qrImageSrc' => null,
        ], ['saveData' => false]));
        $this->assertStringContainsString('font-family: Verdana, sans-serif;', $themed);
        $this->assertStringNotContainsString('Helvetica', $themed);
    }

    public function testACallerThatOmitsTheBrandGetsTheShopName(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');
        // Earlier tests of the run may have left data in the shared renderer
        service('renderer')->resetData();

        $html = view('IgniterShop\Mail\Views\Email\frame', [
            'subject' => 'S', 'locale' => null, 'content' => '<p>C</p>',
            'action'  => null, 'footer' => null, 'footerHtml' => null, 'width' => null,
        ], ['saveData' => false]);

        $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $html);
    }

    public function testTheTextHeaderUsesTheHeadingFont(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');

        $html = $this->withConfig(['emailHeadingFont' => 'Georgia, serif'], fn (): string => $this->frame(['brand' => 'Jan Demo - DEMO']));

        $this->assertStringContainsString('font-family: Georgia, serif; font-size: 18px; font-weight: bold; color: #1c1917;" data-mail-brand>Jan Demo - DEMO</td>', $html);
    }

    public function testFontStacksNeedBalancedSingleQuotes(): void
    {
        $fonts = static function (string $stack): string {
            $config            = config(Mail::class);
            $before            = $config->emailFont;
            $config->emailFont = $stack;

            try {
                return $config->emailTheme()['font'];
            } finally {
                $config->emailFont = $before;
            }
        };
        $default = 'Helvetica, Arial, sans-serif';

        $this->assertSame("'Segoe UI', Arial, sans-serif", $fonts("'Segoe UI', Arial, sans-serif"));
        $this->assertSame("Georgia, 'Times New Roman', serif", $fonts("Georgia, 'Times New Roman', serif"));
        // A stack with a quote cut off at its start (as .env loading can leave it), and other unbalanced or double quotes
        $this->assertSame($default, $fonts("Segoe UI', Arial, sans-serif"));
        $this->assertSame($default, $fonts("'Segoe UI, Arial"));
        $this->assertSame($default, $fonts("'Segoe UI', 'Arial"));
        $this->assertSame($default, $fonts('"Segoe UI", Arial'));
        $this->assertSame($default, $fonts('Arial,, serif'));
        $this->assertSame($default, $fonts(str_repeat('Arial, ', 40) . 'serif'), 'more than 200 characters');
    }

    public function testColoursAndFontsComeFromTheConfig(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');

        $html = $this->withConfig([
            'emailBackgroundColor' => '#faf5ee', 'emailCardColor' => '#fffdf9', 'emailBorderColor' => '#e8dccb',
            'emailTextColor'       => '#3b2f2a', 'emailMutedColor' => '#8a7a6e', 'emailBarColor' => '#b45309',
            'emailAccentColor'     => '#b45309', 'emailButtonTextColor' => '#fff',
            'emailFont'            => 'Verdana, sans-serif', 'emailHeadingFont' => "Georgia, 'Times New Roman', serif",
        ], fn (): string => $this->frame([
            'content' => '<h1 style="margin: 0;">Nadpis</h1><p>Text</p>',
            'action'  => ['url' => 'https://example.com/a', 'label' => 'A'], 'footer' => 'F',
        ]));

        $this->assertStringContainsString('<body style="margin: 0; padding: 0; background-color: #faf5ee;">', $html);
        $this->assertStringContainsString('background-color: #fffdf9; border: 1px solid #e8dccb; border-top: 4px solid #b45309; border-radius: 12px; font-family: Verdana, sans-serif;', $html);
        $this->assertStringContainsString('line-height: 24px; color: #3b2f2a;', $html);
        $this->assertStringContainsString('bgcolor="#b45309"', $html);
        $this->assertStringContainsString('color: #fff; text-decoration: none;', $html);
        $this->assertStringContainsString('color: #8a7a6e;" data-mail-footer>', $html);
        $this->assertStringContainsString("font-family: Georgia, 'Times New Roman', serif; font-size: 18px; font-weight: bold; color: #3b2f2a;\" data-mail-brand>Demo Shop", $html);
        $this->assertStringContainsString("<h1 style=\"font-family: Georgia, 'Times New Roman', serif; margin: 0;\">Nadpis</h1>", $html);
        $this->assertStringContainsString('<p>Text</p>', $html);
    }

    public function testTheButtonsOfAccountEmailsFollowTheTheme(): void
    {
        $who  = ['user' => new User(['username' => 'jane']), 'ipAddress' => '127.0.0.1', 'userAgent' => 'Test', 'date' => '2026-12-09'];
        $mail = [
            'IgniterShop\Users\Views\Email\magic_link_email'   => ['token' => 'abc'],
            'IgniterShop\Users\Views\Email\staff_invite_email' => ['link' => 'https://example.com/invite', 'days' => 3],
        ];

        foreach ($mail as $view => $data) {
            $default = view($view, $data + $who, ['saveData' => false]);
            $this->assertStringContainsString('bgcolor="#1c1917"', $default, $view);
            $this->assertStringContainsString('font-weight: bold; color: #ffffff; text-decoration: none;', $default, $view);

            $themed = $this->withConfig(
                ['emailAccentColor' => '#b45309', 'emailButtonTextColor' => '#fefce8', 'emailFont' => 'Verdana, sans-serif'],
                static fn (): string => view($view, $data + $who, ['saveData' => false]),
            );
            $this->assertStringContainsString('bgcolor="#b45309"', $themed, $view);
            $this->assertStringContainsString('font-family: Verdana, sans-serif; font-size: 15px; font-weight: bold; color: #fefce8;', $themed, $view);
        }
    }

    public function testInvalidValuesFallBackToTheDefaults(): void
    {
        $theme = $this->withConfig([
            'emailBackgroundColor' => 'red', 'emailCardColor' => 'url(x)', 'emailBarColor' => '#12',
            'emailFont'            => 'Arial; background: url(x)', 'emailHeadingFont' => 'a"onload="x', 'emailLogoWidth' => 5000,
        ], static fn (): array => config(Mail::class)->emailTheme());

        $this->assertSame('#f5f5f4', $theme['background']);
        $this->assertSame('#ffffff', $theme['card']);
        $this->assertSame('', $theme['bar']);
        $this->assertSame('Helvetica, Arial, sans-serif', $theme['font']);
        $this->assertSame('Helvetica, Arial, sans-serif', $theme['headingFont']);
        $this->assertSame(600, $theme['logoWidth']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function frame(array $data): string
    {
        return view('IgniterShop\Mail\Views\Email\frame', [
            'subject' => 'S', 'locale' => null, 'brand' => null, 'content' => '<p>C</p>',
            'action'  => null, 'footer' => null, 'footerHtml' => null, 'width' => null, ...$data,
        ], ['saveData' => false]);
    }

    /**
     * @template T
     *
     * @param array<string, mixed> $values Config\Mail properties
     * @param callable(): T        $run
     *
     * @return T
     */
    private function withConfig(array $values, callable $run): mixed
    {
        $config = config(Mail::class);
        $before = [];

        foreach ($values as $property => $value) {
            $before[$property]   = $config->{$property};
            $config->{$property} = $value;
        }

        try {
            return $run();
        } finally {
            foreach ($before as $property => $value) {
                $config->{$property} = $value;
            }
        }
    }
}
