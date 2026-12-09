<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * @internal
 */
final class AboutPageTest extends AdminFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testWithoutATitleThereIsNoPageAndNoFooterLink(): void
    {
        $this->assertStringNotContainsString('data-footer-about', (string) $this->get('/')->response()->getBody());

        $this->expectException(PageNotFoundException::class);
        $this->get('about');
    }

    public function testTheAdminFillsThePage(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'eyebrow'   => 'Náš tím',
            'title'     => 'Robíme veci, ktoré',
            'accent'    => 'vydržia.',
            'text'      => "Prvý odsek.\n\nDruhý <b>odsek</b>.",
            'photoAlt'  => 'Dielňa',
            'stats'     => [['value' => '2010', 'label' => 'rok začiatku'], ['value' => '500+', 'label' => 'zákazníkov'], ['value' => '', 'label' => '']],
            'people'    => [['name' => 'Jana Demo', 'role' => 'návrhy', 'phone' => '555 0100', 'photo' => ''], ['name' => 'Peter Demo', 'role' => 'výroba', 'phone' => '', 'photo' => '']],
            'steps'     => [['title' => 'Navrhneme', 'text' => 'Tvar a <i>meno</i>.'], ['title' => 'Zabalíme', 'text' => 'Do krabice.']],
            'signature' => 'Jana a Peter',
            'ctaTitle'  => 'Potrebujete viac?',
            'ctaLabel'  => 'Zistiť viac',
            'ctaUrl'    => 'https://example.com',
        ]);

        $result->assertRedirectTo(url_to('admin-about-settings'));
        Services::resetSingle('settings');

        $page = $this->get('about');
        $page->assertOK();
        $body = (string) $page->response()->getBody();

        $this->assertMatchesRegularExpression('#<h1 id="about-title"[^>]*>\s*Robíme veci, ktoré\s*<span class="text-accent-ink">vydržia\.</span>#', $body);
        $this->assertStringContainsString('<p class="mt-6 max-w-xl text-lg leading-relaxed sm:text-xl">Prvý odsek.</p>', $body);
        $this->assertStringContainsString('<p>Druhý &lt;b&gt;odsek&lt;/b&gt;.</p>', $body);
        $this->assertSame(2, substr_count($body, '<dt class="font-sans'));
        $this->assertStringContainsString('href="tel:5550100"', $body);
        $this->assertStringNotContainsString('secret.jpg', $body);
        $this->assertStringContainsString('Peter Demo', $body);
        $this->assertStringContainsString('Potrebujete viac?', $body);
        $this->assertStringContainsString('data-about-steps', $body);
        $this->assertStringContainsString(lang('Shop.about.steps'), $body);
        $this->assertSame(2, substr_count($body, 'class="timeline-step'));
        $this->assertStringContainsString('Tvar a &lt;i&gt;meno&lt;/i&gt;.', $body);
        // The first paragraph sits by the photo, the rest is the signed letter
        $this->assertStringContainsString('data-about-letter', $body);
        $this->assertStringContainsString(lang('Shop.about.withLove'), $body);
        $this->assertSame(2, substr_count($body, 'Jana a Peter'));
        $this->assertStringContainsString('<meta name="description" content="Prvý odsek.">', $body);

        // Linked from the footer now
        $this->assertStringContainsString('data-footer-about', (string) $this->get('/')->response()->getBody());
    }
}
