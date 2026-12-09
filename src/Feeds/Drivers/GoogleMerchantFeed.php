<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Drivers;

use CodeIgniter\I18n\Time;
use IgniterShop\Feeds\Data\FeedItem;
use IgniterShop\Shop\Enums\StockState;
use Override;
use XMLWriter;

/**
 * Google Merchant Center product data as RSS 2.0 with the `g:` namespace,
 * one item per variant. Variants of one product share `g:item_group_id`.
 * Also read by Meta (Facebook and Instagram shops) as a data feed.
 *
 * @see https://support.google.com/merchants/answer/7052112
 */
class GoogleMerchantFeed extends XmlFeed
{
    public const string NAMESPACE = 'http://base.google.com/ns/1.0';

    /**
     * Google's limits on the fields.
     */
    private const int TITLE_LENGTH = 150;

    private const int DESCRIPTION_LENGTH = 5000;
    private const int TYPE_LENGTH        = 750;
    private const int ADDITIONAL_IMAGES  = 10;

    #[Override]
    public function name(): string
    {
        return 'Google Merchant Center';
    }

    #[Override]
    public function write(XMLWriter $xml, iterable $items): int
    {
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', self::NAMESPACE);
        $xml->startElement('channel');
        $this->element($xml, 'title', (string) setting('Shop.name'));
        $xml->writeElement('link', base_url());
        $this->element($xml, 'description', lang('Feeds.google.description', [(string) setting('Shop.name')]));

        $count = 0;

        foreach ($items as $item) {
            $this->item($xml, $item);
            $count++;
        }

        $xml->endElement();
        $xml->endElement();

        return $count;
    }

    /**
     * "12.34 EUR".
     */
    public static function price(int $cents, string $currency): string
    {
        return self::decimal($cents) . ' ' . $currency;
    }

    public static function availability(StockState $stock): string
    {
        return match ($stock) {
            StockState::InStock => 'in_stock',
            // Google has no "made to order"; it is a backorder with a date
            StockState::Backorder, StockState::MadeToOrder => 'backorder',
            StockState::OutOfStock                         => 'out_of_stock',
        };
    }

    private function item(XMLWriter $xml, FeedItem $item): void
    {
        $xml->startElement('item');
        $this->element($xml, 'g:id', $item->sku);
        $this->element($xml, 'g:item_group_id', $item->groupId);
        $this->element($xml, 'g:title', $item->title, self::TITLE_LENGTH);
        $this->element($xml, 'g:description', $item->description, self::DESCRIPTION_LENGTH);
        $this->element($xml, 'g:link', $item->url);
        $this->element($xml, 'g:image_link', $item->mainImage());

        foreach ($item->additionalImages(self::ADDITIONAL_IMAGES) as $image) {
            $this->element($xml, 'g:additional_image_link', $image);
        }

        $this->element($xml, 'g:availability', self::availability($item->stock));

        if ($item->stock->shipsLater()) {
            // Google requires the date a backordered product ships
            $this->element($xml, 'g:availability_date', Time::today()->addDays($item->deliveryDays)->format(DATE_ATOM));
        }

        if ($item->isDiscounted()) {
            $this->element($xml, 'g:price', self::price((int) $item->compareAtGross, $item->currency));
            $this->element($xml, 'g:sale_price', self::price($item->priceGross, $item->currency));
        } else {
            $this->element($xml, 'g:price', self::price($item->priceGross, $item->currency));
        }

        $this->element($xml, 'g:brand', $item->brand);

        if ($item->gtin !== null && $item->gtin !== '') {
            $this->element($xml, 'g:gtin', $item->gtin);
        } else {
            $this->element($xml, 'g:identifier_exists', 'no');
        }

        $this->element($xml, 'g:condition', 'new');

        if ($item->categoryPath !== []) {
            $this->element($xml, 'g:product_type', implode(' > ', $item->categoryPath), self::TYPE_LENGTH);
        }

        $this->element($xml, 'g:color', $item->colour, 100);

        if ($item->weightGrams !== null && $item->weightGrams > 0) {
            $this->element($xml, 'g:shipping_weight', $item->weightGrams . ' g');
        }

        $xml->endElement();
    }
}
