<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Core\Config\PrivatePaths;
use IgniterShop\Core\Filters\NoIndex;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * The central noindex header for private pages, and the Organization and
 * WebSite data of the home page.
 *
 * @internal
 */
final class PrivatePagesSeoTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        // The response service is shared between the requests of a test run:
        // what an earlier page set must not look like this page's own header
        service('response')->removeHeader(NoIndex::HEADER);
    }

    public function testPrivatePagesAreNoindexWithoutHavingToSayIt(): void
    {
        // None of these controllers sets the header itself
        foreach (['cart', 'login', 'register', 'withdrawal', 'complaint', Locales::second() . '/cart'] as $path) {
            service('response')->removeHeader(NoIndex::HEADER);
            $result = $this->get($path);

            $this->assertSame(NoIndex::VALUE, $result->response()->getHeaderLine(NoIndex::HEADER), $path);
        }
    }

    public function testPublicPagesAreLeftAlone(): void
    {
        // The prefixed home page has no path segment left after its language
        setting('Languages.enabled', [Locales::second()]);

        foreach (['/', Locales::second(), 'sitemap.xml', 'robots.txt'] as $path) {
            service('response')->removeHeader(NoIndex::HEADER);
            $this->assertFalse($this->get($path)->response()->hasHeader(NoIndex::HEADER), $path);
        }
    }

    public function testAPageThatSetsItsOwnHeaderKeepsIt(): void
    {
        // The wishlist sets "noindex" on its own
        $this->assertSame('noindex', $this->get('wishlist')->response()->getHeaderLine(NoIndex::HEADER));
    }

    public function testAPackageCanAddAPrivatePath(): void
    {
        $this->assertFalse($this->get('sitemap.xml')->response()->hasHeader(NoIndex::HEADER));
        service('response')->removeHeader(NoIndex::HEADER);

        config(PrivatePaths::class)->paths[] = 'sitemap.xml';

        $this->assertSame(NoIndex::VALUE, $this->get('sitemap.xml')->response()->getHeaderLine(NoIndex::HEADER));
    }

    public function testHomePageDescribesTheOrganizationAndTheSearchBox(): void
    {
        setting('Shop.name', 'Klapak');
        setting('Seller.companyName', 'Klapak s.r.o.');
        setting('Seller.street', 'Hlavna 1');
        setting('Seller.city', 'Zilina');
        setting('Seller.zip', '01001');
        setting('Seller.countryCode', 'SK');
        setting('Seller.email', 'hello@example.test');
        setting('Home.instagramUrl', 'https://www.instagram.com/klapak');

        $body = (string) $this->get('/')->response()->getBody();

        $blocks = $this->jsonLdBlocks($body);
        $this->assertCount(2, $blocks);

        [$organization, $website] = $blocks;
        $this->assertSame('Organization', $organization['@type']);
        $this->assertSame('Klapak', $organization['name']);
        $this->assertSame(url_to('home'), $organization['url']);
        $this->assertSame('Klapak s.r.o.', $organization['legalName']);
        $this->assertSame(
            ['@type' => 'PostalAddress', 'streetAddress' => 'Hlavna 1', 'addressLocality' => 'Zilina', 'postalCode' => '01001', 'addressCountry' => 'SK'],
            $organization['address'],
        );
        $this->assertSame('hello@example.test', $organization['email']);
        $this->assertSame(['https://www.instagram.com/klapak'], $organization['sameAs']);
        $this->assertArrayNotHasKey('telephone', $organization);

        $this->assertSame('WebSite', $website['@type']);
        $this->assertSame(url_to('search') . '?q={search_term_string}', $website['potentialAction']['target']['urlTemplate']);
        $this->assertSame('required name=search_term_string', $website['potentialAction']['query-input']);
    }

    public function testOrganizationLeavesOutWhatIsNotSet(): void
    {
        setting('Shop.name', 'Klapak');
        setting('Home.instagramUrl', 'javascript:alert(1)');

        $organization = $this->jsonLdBlocks((string) $this->get('/')->response()->getBody())[0];

        $this->assertArrayNotHasKey('sameAs', $organization);
        $this->assertArrayNotHasKey('legalName', $organization);
    }

    public function testOrganizationHasTheEmailLogoAndTheReturnPolicy(): void
    {
        setting('Shop.name', 'Klapak');
        setting('Seller.countryCode', 'sk');
        config(Mail::class)->emailLogo = '/img/mail.png';

        $organization = $this->jsonLdBlocks((string) $this->get('/')->response()->getBody())[0];

        $this->assertSame(base_url('img/mail.png'), $organization['logo']);
        $this->assertSame(
            ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => 'SK', 'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow', 'merchantReturnDays' => 14],
            $organization['hasMerchantReturnPolicy'],
        );

        setting('Shop.returnDays', '30');

        $organization = $this->jsonLdBlocks((string) $this->get('/')->response()->getBody())[0];

        $this->assertSame(30, $organization['hasMerchantReturnPolicy']['merchantReturnDays']);
    }

    public function testOrganizationHasNoLogoWithoutAnEmailLogo(): void
    {
        setting('Shop.name', 'Klapak');
        config(Mail::class)->emailLogo = '';

        $this->assertArrayNotHasKey('logo', $this->jsonLdBlocks((string) $this->get('/')->response()->getBody())[0]);
    }

    public function testHomeTitleIsTheShopNameUnlessSet(): void
    {
        setting('Shop.name', 'Klapak');

        $this->assertStringContainsString('<title>Klapak</title>', (string) $this->get('/')->response()->getBody());

        setting('Shop.homeTitle', 'Gifts & decor | Klapak');

        $this->assertStringContainsString('<title>Gifts &amp; decor | Klapak</title>', (string) $this->get('/')->response()->getBody());
    }

    public function testOtherPagesCarryNoOrganizationData(): void
    {
        $this->assertSame([], $this->jsonLdBlocks((string) $this->get('search')->response()->getBody()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function jsonLdBlocks(string $body): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $body, $matches);

        return array_map(static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
    }
}
