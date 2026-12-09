<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\ViewModels\Breadcrumbs;
use IgniterShop\Shop\ViewModels\CategoryView;

/**
 * @internal
 */
final class BreadcrumbsTest extends CIUnitTestCase
{
    public function testHomeThenTheCategoriesThenThePage(): void
    {
        $trail = [new CategoryView(1, 'Accessories', 'accessories'), new CategoryView(2, 'Hats', 'hats')];

        $breadcrumbs = Breadcrumbs::to('Home', 'https://example.com/', $trail, ['name' => 'Beanie', 'url' => 'https://example.com/p/beanie']);

        $this->assertSame(['Home', 'Accessories', 'Hats', 'Beanie'], array_column($breadcrumbs->items, 'name'));
        $this->assertSame(url_to('shop-category', 'hats'), $breadcrumbs->items[2]['url']);
    }

    public function testJsonLdIsABreadcrumbListSafeInsideAScript(): void
    {
        $breadcrumbs = new Breadcrumbs([
            ['name' => 'Home', 'url' => 'https://example.com/'],
            ['name' => '</script><b>Hats</b>', 'url' => 'https://example.com/c/hats'],
        ]);

        $json = $breadcrumbs->jsonLd();
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertSame('BreadcrumbList', $data['@type']);
        $this->assertSame(2, $data['itemListElement'][1]['position']);
        $this->assertSame('</script><b>Hats</b>', $data['itemListElement'][1]['name']);
        $this->assertSame('https://example.com/c/hats', $data['itemListElement'][1]['item']);
    }
}
