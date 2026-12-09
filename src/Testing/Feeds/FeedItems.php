<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Feeds;

use IgniterShop\Feeds\Contracts\FeedInterface;
use IgniterShop\Feeds\Data\FeedItem;
use IgniterShop\Shop\Enums\StockState;
use RuntimeException;
use SimpleXMLElement;
use XMLWriter;

/**
 * Feed items for driver tests, and the XML a driver writes for them.
 */
final class FeedItems
{
    /**
     * A demo item; any field can be overridden by name.
     *
     * @param array<string, mixed> $overrides
     */
    public static function item(array $overrides = []): FeedItem
    {
        $fields = array_merge([
            'productId'      => 7,
            'variantId'      => 11,
            'sku'            => 'TOTE-GREEN',
            'groupId'        => null,
            'title'          => 'Tote bag',
            'productName'    => 'Tote bag',
            'variantLabel'   => '',
            'description'    => 'A sturdy bag.',
            'url'            => 'https://shop.example/p/tote-bag',
            'images'         => ['https://shop.example/media/a-1280.jpg', 'https://shop.example/media/b-1280.jpg'],
            'priceGross'     => 1234,
            'compareAtGross' => null,
            'currency'       => 'EUR',
            'stock'          => StockState::InStock,
            'deliveryDays'   => 0,
            'gtin'           => null,
            'brand'          => 'Demo Shop',
            'categoryPath'   => ['Accessories', 'Bags'],
            'colour'         => null,
            'weightGrams'    => null,
            'options'        => [],
            'specs'          => [],
        ], $overrides);

        return new FeedItem(...$fields);
    }

    /**
     * @param list<FeedItem> $items
     */
    public static function render(FeedInterface $feed, array $items): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $feed->write($xml, $items);
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * @param list<FeedItem> $items
     */
    public static function parse(FeedInterface $feed, array $items): SimpleXMLElement
    {
        $document = simplexml_load_string(self::render($feed, $items));

        if (! $document instanceof SimpleXMLElement) {
            throw new RuntimeException('The feed is not well-formed XML.');
        }

        return $document;
    }
}
