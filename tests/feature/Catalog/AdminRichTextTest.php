<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class AdminRichTextTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/rich-text-preview');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testPreviewRendersTheTypedDescription(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/rich-text-preview?' . http_build_query([
            'locale'       => Locales::default(),
            'field'        => 'description',
            'translations' => [Locales::default() => ['description' => "**Dub**, olejovaný\n\n- 40 cm\n\n<img src=x onerror=alert(1)>"]],
        ]));

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('<strong>Dub</strong>', $body);
        $this->assertStringContainsString('<li>40 cm</li>', $body);
        $this->assertStringNotContainsString('<img', $body);
    }

    public function testAnEmptyPreviewSaysSo(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/rich-text-preview?locale=' . Locales::default() . '&field=description');

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.richText.previewEmpty'));
    }

    public function testTheProductFormHasTheFormattingButtons(): void
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $productId  = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Stolík', 'description' => 'Masív **dub**.']], ['sku' => 'JACKET-1', 'price_gross' => 9900]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId);

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('x-data="markdownEditor"', $body);
        $this->assertStringContainsString('admin/catalog/rich-text-preview', $body);
        // The stored text is shown as typed, escaped
        $this->assertStringContainsString('Masív **dub**.</textarea>', $body);
    }
}
