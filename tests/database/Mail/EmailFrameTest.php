<?php

declare(strict_types=1);

namespace Tests\Database\Mail;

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
}
