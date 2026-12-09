<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use Closure;
use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Shop\ViewModels\Manufacturer;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * Product images, GPSR safety information and the made-to-measure note on
 * the storefront.
 *
 * @internal
 */
final class ProductMediaSafetyTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private const string PATH_A = 'a1/a1000000000000000000000000000000';
    private const string PATH_B = 'b2/b2000000000000000000000000000000';

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    /**
     * @var (Closure(): void)|null
     */
    private ?Closure $toEnglish = null;

    protected function setUp(): void
    {
        parent::setUp();
        // The settings service caches what it read; start from the database.
        Services::resetSingle('settings');

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        if ($this->toEnglish instanceof Closure) {
            Events::removeListener('post_controller_constructor', $this->toEnglish);
        }
        // Saved seller details must not outlive the rolled-back test.
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testGalleryRendersResponsiveImagesAndThumbnails(): void
    {
        $productId = $this->product('Ceramic mug', 'MUG-1');
        $variantId = $this->products->addVariant($productId, ['sku' => 'MUG-2', 'price_gross' => 3490]);
        $this->image($productId, self::PATH_A, 1600, 1000, 'Mug from the front', 0);
        $this->image($productId, self::PATH_B, 500, 400, null, 1, $variantId, false);

        $body = $this->body('p/ceramic-mug');

        $this->assertStringContainsString('x-data="productGallery"', $body);
        $this->assertStringContainsString('<source type="image/webp" srcset="' . $this->url(self::PATH_A, 320, 'webp') . ' 320w, ' . $this->url(self::PATH_A, 640, 'webp') . ' 640w, ' . $this->url(self::PATH_A, 1280, 'webp') . ' 1280w"', $body);
        $this->assertStringContainsString('src="' . $this->url(self::PATH_A, 640, 'jpg') . '" srcset="' . $this->url(self::PATH_A, 320, 'jpg') . ' 320w, ' . $this->url(self::PATH_A, 640, 'jpg') . ' 640w, ' . $this->url(self::PATH_A, 1280, 'jpg') . ' 1280w"', $body);
        // The size of the largest rendition, so the page does not jump.
        $this->assertMatchesRegularExpression('#width="1280" height="800"\s+alt="Mug from the front"[^>]*fetchpriority="high"#', $body);

        // The second image: no WebP, not upscaled, lazy, described by the product name.
        $this->assertStringNotContainsString($this->url(self::PATH_B, 320, 'webp'), $body);
        $this->assertStringNotContainsString($this->url(self::PATH_B, 640, 'jpg'), $body);
        $this->assertMatchesRegularExpression('#width="500" height="400"\s+alt="Ceramic mug"[^>]*loading="lazy"#', $body);
        $this->assertStringContainsString('data-variant-id="' . $variantId . '" hidden', $body);

        // Thumbnails link to the full image without JavaScript.
        $this->assertStringContainsString('<a href="' . $this->url(self::PATH_B, 500, 'jpg') . '" hx-boost="false" data-gallery-thumb data-index="1"', $body);
        $this->assertStringContainsString('aria-label="' . esc(lang('Shop.gallery.show', [2, 2, 'Ceramic mug'])) . '"', $body);
        // Nothing inline for the Content Security Policy.
        $this->assertSame(1, preg_match('#<section aria-label="' . preg_quote(lang('Shop.gallery.label'), '#') . '".*?</section>#s', $body, $gallery));
        $this->assertStringNotContainsString('style=', $gallery[0]);
        $this->assertStringNotContainsString('<script', $gallery[0]);
        // The links around the main images are blocks, so a photo fills the
        // square frame at any width: a flex item would keep the width the
        // image asks for in `sizes` and leave a band on a wide screen.
        $this->assertSame(2, preg_match_all('#data-lightbox="product"[^>]*class="block aspect-square #', $gallery[0]));
        $this->assertSame(0, preg_match('#data-lightbox="product"[^>]*class="[^"]*\bflex\b#', $gallery[0]));
    }

    public function testSingleImageNeedsNoGalleryScript(): void
    {
        $productId = $this->product('Linen tote', 'TOTE-1');
        $this->image($productId, self::PATH_A, 800, 800, null, 0);

        $body = $this->body('p/linen-tote');

        $this->assertStringContainsString($this->url(self::PATH_A, 800, 'jpg') . ' 800w', $body);
        $this->assertStringNotContainsString('x-data="productGallery"', $body);
        $this->assertStringNotContainsString('data-gallery-thumb', $body);
        // The full-screen viewer still opens it
        $this->assertStringContainsString('data-lightbox="product"', $body);
        $this->assertStringContainsString('id="lightbox-template"', $body);
    }

    public function testARenderingIsMarkedAsAVisualisation(): void
    {
        $productId = $this->product('Girlanda', 'GIRL-1');
        $this->image($productId, self::PATH_A, 1600, 1600, 'Render', 0);
        $this->image($productId, self::PATH_B, 800, 800, 'Fotka', 1);
        $this->db->table('product_images')->where('path', self::PATH_A)->update(['kind' => 'render']);

        $body = $this->body('p/girlanda');

        // One badge, on the rendering only
        $this->assertSame(1, substr_count($body, 'title="' . esc(lang('Shop.gallery.renderHint'), 'attr') . '"'));
        $this->assertMatchesRegularExpression('#' . preg_quote($this->url(self::PATH_A, 1280, 'jpg'), '#') . '.*?<figcaption[^>]*>\s*' . preg_quote(esc(lang('Shop.gallery.render')), '#') . '#s', $body);
        // The full-screen viewer says it too
        $this->assertSame(1, substr_count($body, 'data-note="' . esc(lang('Shop.gallery.render') . ': ' . lang('Shop.gallery.renderHint'), 'attr') . '"'));
    }

    public function testAnAiEditedPhotoIsMarkedInTheGalleryAndTheViewer(): void
    {
        $productId = $this->product('Podtácky', 'PODT-1');
        $this->image($productId, self::PATH_A, 1600, 1600, 'Zátišie', 0);
        $this->image($productId, self::PATH_B, 800, 800, 'Fotka', 1);
        $this->db->table('product_images')->where('path', self::PATH_A)->update(['kind' => 'ai']);

        $body = $this->body('p/podtacky');

        // The badge on the image, and the same notice for the full-screen viewer
        $this->assertMatchesRegularExpression('#' . preg_quote($this->url(self::PATH_A, 1280, 'jpg'), '#') . '.*?<figcaption[^>]*>\s*' . preg_quote(esc(lang('Shop.gallery.ai')), '#') . '#s', $body);
        $this->assertSame(1, substr_count($body, 'data-note="' . esc(lang('Shop.gallery.ai') . ': ' . lang('Shop.gallery.aiHint'), 'attr') . '"'));
        $this->assertStringContainsString('data-lightbox-note', $body);
        // The plain photo carries neither
        $this->assertSame(1, substr_count($body, 'data-note='));
        $this->assertStringNotContainsString(esc(lang('Shop.gallery.render')), $body);
    }

    public function testProductWithoutImagesHasNoGalleryOrOgImage(): void
    {
        $this->product('Linen tote', 'TOTE-1');

        $body = $this->body('p/linen-tote');

        $this->assertStringNotContainsString('<picture>', $body);
        $this->assertStringNotContainsString('og:image', $body);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $body);
        $this->assertArrayNotHasKey('image', $this->jsonLd($body));
    }

    public function testOgImageAndJsonLdUseTheLargestRenditions(): void
    {
        $productId = $this->product('Ceramic mug', 'MUG-1');
        $this->image($productId, self::PATH_B, 900, 600, 'Zboku', 1);
        $this->image($productId, self::PATH_A, 1600, 1000, 'Spredu', 0);

        $body = $this->body('p/ceramic-mug');

        $this->assertStringContainsString('<meta property="og:image" content="' . $this->url(self::PATH_A, 1280, 'jpg') . '">', $body);
        $this->assertStringContainsString('<meta property="og:image:width" content="1280">', $body);
        $this->assertStringContainsString('<meta property="og:image:height" content="800">', $body);
        $this->assertStringContainsString('<meta property="og:image:alt" content="Spredu">', $body);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $body);
        $this->assertSame([$this->url(self::PATH_A, 1280, 'jpg'), $this->url(self::PATH_B, 900, 'jpg')], $this->jsonLd($body)['image']);
    }

    public function testCardsShowTheMainImageLazily(): void
    {
        $productId = $this->product('Ceramic mug', 'MUG-1');
        $this->image($productId, self::PATH_B, 900, 600, null, 1);
        $this->image($productId, self::PATH_A, 1600, 1000, 'Spredu', 0);
        $this->product('Bez obrázka', 'BEZ-1');

        $body = $this->body('search?q=mug');

        $this->assertMatchesRegularExpression('#src="' . preg_quote($this->url(self::PATH_A, 640, 'jpg'), '#') . '"[^>]*width="1280" height="800"\s+alt="Spredu"[^>]*loading="lazy"#', $body);
        $this->assertStringNotContainsString(self::PATH_B, $body);
        $this->assertSame(1, substr_count($body, '<picture>'));

        // The home page shows it twice: eager in the hero slideshow, lazy in the row
        $home = $this->body('/');
        $this->assertSame(2, substr_count($home, '<picture>'));
        $this->assertSame(1, substr_count($home, 'fetchpriority="high"'));
    }

    public function testSafetyBlockNamesTheSellerAsManufacturer(): void
    {
        (new SellerSettings())->save([
            'companyName' => 'Ján Demo - DEMO',
            'street'      => 'Market Street 7',
            'zip'         => '54321',
            'city'        => 'Lakeside',
            'countryCode' => 'SK',
            'email'       => 'store@example.com',
        ]);
        $productId = $this->product('Ceramic mug', 'MUG-1');
        $this->products->addVariant($productId, ['sku' => 'MUG-2', 'price_gross' => 3490]);

        $body = $this->body('p/ceramic-mug');

        $this->assertStringContainsString('<h2 id="product-safety" class="font-display text-3xl leading-none lg:text-4xl">' . lang('Shop.safety.title') . '</h2>', $body);
        $this->assertStringContainsString('Ceramic mug, ' . esc(lang('Shop.safety.skus', ['MUG-1, MUG-2'])), $body);
        $this->assertMatchesRegularExpression('#<address class="not-italic">\s*Ján Demo - DEMO\s*<br>Market Street 7\s*<br>54321 Lakeside\s*<br>' . preg_quote(Manufacturer::countryName('SK', Locales::default()), '#') . '\s*<br><a href="mailto:store@example.com"#u', $body);
        // No safety texts entered: no empty headings.
        $this->assertStringNotContainsString(lang('Shop.safety.warnings'), $body);
        $this->assertStringNotContainsString(lang('Shop.safety.care'), $body);
    }

    public function testSafetyAndCareTextsAreEscapedPlainText(): void
    {
        $this->product('Ceramic mug', 'MUG-1', [
            'safety_info'       => "Nevhodné pre deti do 3 rokov.\n<script>alert(1)</script>",
            'care_instructions' => 'Umývajte ručne & sušte.',
        ]);

        $body = $this->body('p/ceramic-mug');

        $this->assertStringContainsString(lang('Shop.safety.warnings'), $body);
        $this->assertStringContainsString("Nevhodné pre deti do 3 rokov.<br />\n&lt;script&gt;alert(1)&lt;/script&gt;", $body);
        $this->assertStringNotContainsString('<script>alert(1)', $body);
        $this->assertStringContainsString('Umývajte ručne &amp; sušte.', $body);
    }

    public function testTheFactsRowShowsCareAndShipping(): void
    {
        $this->product('Taška', 'BAG-1');
        $this->assertStringNotContainsString('data-product-facts', $this->body('p/taska'));

        (new ShopSettings())->save(['name' => 'Demo', 'description' => '', 'logo' => '', 'deliveryNote' => 'Kuriér 4,90 €, zadarmo od 60 €.']);
        Services::resetSingle('settings');
        $this->product('Ceramic mug', 'MUG-1', ['care_instructions' => 'Olejujte raz ročne.']);
        $custom = $this->product('Tailored jacket', 'JACKET-1');
        model(ProductModel::class, false)->update($custom, ['is_made_to_measure' => 1]);

        $body = $this->body('p/ceramic-mug');
        $this->assertStringContainsString('data-product-facts', $body);
        $this->assertMatchesRegularExpression('#id="product-care"[^>]*>' . preg_quote(esc(lang('Shop.safety.care')), '#') . '</h2>\s*<p[^>]*>Olejujte raz ročne\.</p>#', $body);
        $this->assertStringContainsString('Kuriér 4,90 €, zadarmo od 60 €.', $body);
        $this->assertStringNotContainsString(esc(lang('Shop.product.noReturn')), $body);

        // A made-to-measure product cannot be returned
        $this->assertStringContainsString('Kuriér 4,90 €, zadarmo od 60 €. ' . esc(lang('Shop.product.noReturn')), $this->body('p/tailored-jacket'));
    }

    public function testEnglishPageFallsBackToSlovakSafetyTexts(): void
    {
        $productId = $this->product('Ceramic mug', 'MUG-1', ['safety_info' => 'Ostré hrany.']);
        $this->products->saveTranslation($productId, Locales::second(), ['name' => 'Stoneware mug', 'care_instructions' => 'Oil it yearly.']);
        $this->inEnglish();

        $body = $this->body('p/stoneware-mug');

        $this->assertStringContainsString('Stoneware mug', $body);
        $this->assertStringContainsString('Ostré hrany.', $body);
        $this->assertStringContainsString('Oil it yearly.', $body);
    }

    public function testMadeToMeasureNoteIsShownOnlyForFlaggedProducts(): void
    {
        $custom = $this->product('Tailored jacket', 'JACKET-1');
        model(ProductModel::class, false)->update($custom, ['is_made_to_measure' => 1]);
        $this->product('Linen tote', 'TOTE-1');

        $this->assertStringContainsString(lang('Shop.product.madeToMeasure'), $this->body('p/tailored-jacket'));
        $this->assertStringNotContainsString(lang('Shop.product.madeToMeasure'), $this->body('p/linen-tote'));
    }

    /**
     * @param array<string, string> $extra
     */
    private function product(string $name, string $sku, array $extra = []): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => $name] + $extra],
            ['sku' => $sku, 'price_gross' => 2490, 'stock_on_hand' => 5],
        );
    }

    private function image(int $productId, string $path, int $width, int $height, ?string $alt, int $position, ?int $variantId = null, bool $hasWebp = true): void
    {
        $this->db->table('product_images')->insert([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'path'       => $path,
            'alt'        => $alt,
            'width'      => $width,
            'height'     => $height,
            'has_webp'   => $hasWebp ? 1 : 0,
            'position'   => $position,
        ]);
    }

    private function url(string $path, int $width, string $format): string
    {
        return base_url('media/products/' . $path . '-' . $width . '.' . $format);
    }

    private function body(string $uri): string
    {
        $result = $this->get($uri);
        $result->assertOK();

        return (string) $result->response()->getBody();
    }

    private function inEnglish(): void
    {
        $this->toEnglish = static function (): void {
            service('request')->setLocale(Locales::second());
        };

        Events::on('post_controller_constructor', $this->toEnglish);
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(string $body): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $body, $match));
        $data = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);

        return $data;
    }
}
