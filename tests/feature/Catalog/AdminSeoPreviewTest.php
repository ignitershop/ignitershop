<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Config\Seo;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;

/**
 * @internal
 */
final class AdminSeoPreviewTest extends AdminFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(Seo::class)->siteName = 'Demo Shop';
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/seo-preview');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testEmptyFieldsShowTheSuggestion(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/seo-preview?' . http_build_query([
            'kind'         => 'category',
            'locale'       => Locales::second(),
            'translations' => [Locales::second() => ['name' => 'Winter hats', 'slug' => '', 'description' => '<p>Warm and soft.</p>']],
        ]));

        $result->assertOK();
        $this->assertStringContainsString(esc('Winter hats | Demo Shop'), $this->section($result, 'title'));
        $this->assertStringContainsString(esc('Warm and soft.'), $this->section($result, 'description'));
        $this->assertStringContainsString(esc('winter-hats'), $this->section($result, 'url'));
        $result->assertSee(lang('Catalog.admin.seo.automatic'));
        $this->assertStringContainsString('data-title="' . esc('Winter hats | Demo Shop', 'attr') . '"', (string) $result->response()->getBody());
    }

    public function testOwnTextsWinAndTheSuggestionCanBeTakenOver(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/seo-preview?' . http_build_query([
            'kind'         => 'category',
            'locale'       => Locales::default(),
            'translations' => [Locales::default() => ['name' => 'Čiapky', 'meta_title' => 'Moje čiapky', 'meta_description' => 'Vlastný popis']],
        ]));

        $this->assertStringContainsString(esc('Moje čiapky'), $this->section($result, 'title'));
        $this->assertStringContainsString(esc('Vlastný popis'), $this->section($result, 'description'));
        $result->assertSee(lang('Catalog.admin.seo.useSuggestion'));
        $this->assertStringContainsString('data-value="' . esc('Čiapky | Demo Shop', 'attr') . '"', (string) $result->response()->getBody());
    }

    public function testAProductIsDescribedByItsShortDescription(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/seo-preview?' . http_build_query([
            'kind'         => 'product',
            'locale'       => Locales::default(),
            'translations' => [Locales::default() => ['name' => 'Čiapka', 'short_description' => 'Krátky popis.', 'description' => 'Dlhý popis.']],
        ]));

        $this->assertStringContainsString(esc('Krátky popis.'), $this->section($result, 'description'));
    }

    public function testAnUnknownLocaleFallsBackToTheDefault(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/seo-preview?' . http_build_query([
            'locale'       => 'xx',
            'translations' => [Locales::default() => ['name' => 'Čiapky'], 'xx' => ['name' => 'Ignored']],
        ]));

        $this->assertStringContainsString(esc('Čiapky | Demo Shop'), $this->section($result, 'title'));
        $result->assertDontSee('Ignored');
    }

    /**
     * The text of one part of the search result (title, description, url).
     */
    private function section(TestResponse $result, string $part): string
    {
        $body = (string) $result->response()->getBody();

        return preg_match('#<div class="seo-result-' . $part . '[^"]*">(.*?)</div>#s', $body, $match) === 1 ? $match[1] : '';
    }
}
