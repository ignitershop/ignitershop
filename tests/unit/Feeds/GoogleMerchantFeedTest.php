<?php

declare(strict_types=1);

namespace Tests\Unit\Feeds;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Feeds\Drivers\GoogleMerchantFeed;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Testing\Feeds\FeedItems;
use SimpleXMLElement;
use Tests\Support\InMemorySettings;

/**
 * @internal
 */
final class GoogleMerchantFeedTest extends CIUnitTestCase
{
    use InMemorySettings;

    protected function setUp(): void
    {
        parent::setUp();

        // The channel title is the shop name, setting('Shop.name')
        $this->useInMemorySettings();
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $this->restoreSettings();

        parent::tearDown();
    }

    public function testRssWithOneItemPerVariant(): void
    {
        $document = FeedItems::parse(new GoogleMerchantFeed(), [
            FeedItems::item(['sku' => 'TOTE-GREEN', 'groupId' => '7', 'title' => 'Tote bag – green', 'colour' => 'green', 'weightGrams' => 450]),
            FeedItems::item(['sku' => 'TOTE-RED', 'groupId' => '7', 'title' => 'Tote bag – red', 'colour' => 'red']),
        ]);

        $this->assertSame('rss', $document->getName());
        $this->assertSame('2.0', (string) $document['version']);
        $this->assertSame(GoogleMerchantFeed::NAMESPACE, $document->getDocNamespaces()['g']);
        $this->assertCount(2, $document->channel->item);

        $first = $this->fields($document->channel->item[0]);
        $this->assertSame('TOTE-GREEN', (string) $first->id);
        $this->assertSame('7', (string) $first->item_group_id);
        $this->assertSame('Tote bag – green', (string) $first->title);
        $this->assertSame('A sturdy bag.', (string) $first->description);
        $this->assertSame('https://shop.example/p/tote-bag', (string) $first->link);
        $this->assertSame('https://shop.example/media/a-1280.jpg', (string) $first->image_link);
        $this->assertSame(['https://shop.example/media/b-1280.jpg'], array_map(strval(...), iterator_to_array($first->additional_image_link, false)));
        $this->assertSame('12.34 EUR', (string) $first->price);
        $this->assertCount(0, $first->sale_price);
        $this->assertSame('in_stock', (string) $first->availability);
        $this->assertSame('Demo Shop', (string) $first->brand);
        $this->assertSame('new', (string) $first->condition);
        $this->assertSame('Accessories > Bags', (string) $first->product_type);
        $this->assertSame('green', (string) $first->color);
        $this->assertSame('450 g', (string) $first->shipping_weight);

        $this->assertCount(0, $this->fields($document->channel->item[1])->shipping_weight);
    }

    public function testAProductOfOneVariantHasNoGroup(): void
    {
        $fields = $this->fields(FeedItems::parse(new GoogleMerchantFeed(), [FeedItems::item()])->channel->item[0]);

        $this->assertCount(0, $fields->item_group_id);
        $this->assertCount(0, $fields->color);
    }

    public function testNamesAreEscaped(): void
    {
        $xml = FeedItems::render(new GoogleMerchantFeed(), [FeedItems::item(['title' => 'Salt & pepper <set>', 'description' => "Cotton & linen\x01 <b>bold</b>"])]);

        $this->assertStringContainsString('<g:title>Salt &amp; pepper &lt;set&gt;</g:title>', $xml);

        $fields = $this->fields(FeedItems::parse(new GoogleMerchantFeed(), [FeedItems::item(['title' => 'Salt & pepper <set>', 'description' => "Cotton & linen\x01 <b>bold</b>"])])->channel->item[0]);
        $this->assertSame('Salt & pepper <set>', (string) $fields->title);
        // A control character would make the whole file unreadable
        $this->assertSame('Cotton & linen <b>bold</b>', (string) $fields->description);
    }

    public function testADiscountIsTheRegularPriceAndASalePrice(): void
    {
        $fields = $this->fields(FeedItems::parse(new GoogleMerchantFeed(), [FeedItems::item(['priceGross' => 990, 'compareAtGross' => 1590])])->channel->item[0]);

        $this->assertSame('15.90 EUR', (string) $fields->price);
        $this->assertSame('9.90 EUR', (string) $fields->sale_price);
    }

    public function testPricesAreFormattedFromCents(): void
    {
        $this->assertSame('0.05 EUR', GoogleMerchantFeed::price(5, 'EUR'));
        $this->assertSame('1200.00 CZK', GoogleMerchantFeed::price(120000, 'CZK'));
    }

    public function testAvailabilityMapping(): void
    {
        $this->assertSame('in_stock', GoogleMerchantFeed::availability(StockState::InStock));
        $this->assertSame('out_of_stock', GoogleMerchantFeed::availability(StockState::OutOfStock));
        $this->assertSame('backorder', GoogleMerchantFeed::availability(StockState::Backorder));
        $this->assertSame('backorder', GoogleMerchantFeed::availability(StockState::MadeToOrder));
    }

    public function testMadeToOrderNamesTheDateItShips(): void
    {
        Time::setTestNow('2026-11-20 10:00:00');

        $fields = $this->fields(FeedItems::parse(new GoogleMerchantFeed(), [FeedItems::item(['stock' => StockState::MadeToOrder, 'deliveryDays' => 10])])->channel->item[0]);

        $this->assertSame('backorder', (string) $fields->availability);
        $this->assertStringStartsWith('2026-11-30T00:00:00', (string) $fields->availability_date);
    }

    public function testABackorderNamesTheDateItShips(): void
    {
        Time::setTestNow('2026-11-20 10:00:00');

        $fields = $this->fields(FeedItems::parse(new GoogleMerchantFeed(), [FeedItems::item(['stock' => StockState::Backorder, 'deliveryDays' => 14])])->channel->item[0]);

        $this->assertSame('backorder', (string) $fields->availability);
        $this->assertStringStartsWith('2026-12-04T00:00:00', (string) $fields->availability_date);
    }

    public function testGtinOrIdentifierExists(): void
    {
        $document = FeedItems::parse(new GoogleMerchantFeed(), [
            FeedItems::item(['sku' => 'A', 'gtin' => '5996425916680']),
            FeedItems::item(['sku' => 'B']),
        ]);

        $withGtin = $this->fields($document->channel->item[0]);
        $this->assertSame('5996425916680', (string) $withGtin->gtin);
        $this->assertCount(0, $withGtin->identifier_exists);

        $without = $this->fields($document->channel->item[1]);
        $this->assertCount(0, $without->gtin);
        $this->assertSame('no', (string) $without->identifier_exists);
    }

    private function fields(SimpleXMLElement $item): SimpleXMLElement
    {
        return $item->children(GoogleMerchantFeed::NAMESPACE);
    }
}
