<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Data\SlugMatch;
use IgniterShop\Shop\Libraries\SlugResolver;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Shop\StorefrontFixtures;

/**
 * @internal
 */
final class SlugResolverTest extends DatabaseTestCase
{
    use StorefrontFixtures;

    protected $seed = TaxRatesSeeder::class;

    public function testALiveSlugInItsLocale(): void
    {
        $productId = $this->product('BAG-1', 1590);

        $match = $this->resolve('produkt-bag-1', Locales::default());

        $this->assertInstanceOf(SlugMatch::class, $match);
        $this->assertSame($productId, $match->id);
        $this->assertTrue($match->isCanonical('produkt-bag-1'));
        $this->assertNull($this->resolve('nothing-here', Locales::default()));
    }

    public function testADefaultLocaleSlugPointsToTheTranslatedOne(): void
    {
        $productId = $this->product('BAG-1', 1590);
        (new ProductService())->saveTranslation($productId, Locales::second(), ['name' => 'Tote', 'slug' => 'tote']);

        $this->assertSame('tote', $this->resolve('produkt-bag-1', Locales::second())?->canonicalSlug);
        // Not the other way round: the Slovak page never knew "tote"
        $this->assertNull($this->resolve('tote', Locales::default()));
    }

    public function testAFormerSlugLeadsStraightToTheLiveOne(): void
    {
        $productId = $this->product('BAG-1', 1590);
        $products  = new ProductService();
        $products->saveTranslation($productId, Locales::default(), ['name' => 'Taška', 'slug' => 'nova-taska']);
        $products->saveTranslation($productId, Locales::default(), ['name' => 'Taška', 'slug' => 'najnovsia-taska']);

        foreach (['produkt-bag-1', 'nova-taska'] as $former) {
            $match = $this->resolve($former, Locales::default());

            $this->assertSame($productId, $match?->id);
            $this->assertSame('najnovsia-taska', $match->canonicalSlug);
            $this->assertFalse($match->isCanonical($former));
        }
    }

    private function resolve(string $slug, string $locale): ?SlugMatch
    {
        return (new SlugResolver(null, Locales::default()))->resolve('product_translations', 'product_id', $slug, $locale);
    }
}
