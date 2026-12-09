<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Contracts;

use IgniterShop\Feeds\Data\FeedItem;
use XMLWriter;

/**
 * A feed format (Google Merchant Center, a comparison site, …). Register it in
 * IgniterShop\Feeds\Config\Feeds::$feeds; it is created without constructor
 * arguments.
 *
 * The generator opens the document (XML declaration, UTF-8) and closes it;
 * the driver writes the root element and one entry per item. Items arrive
 * one at a time from a generator, so a driver must not collect them.
 */
interface FeedInterface
{
    /**
     * Name shown in the admin, e.g. "Google Merchant Center".
     */
    public function name(): string;

    /**
     * Content-Type header of the served file.
     */
    public function contentType(): string;

    /**
     * @param iterable<FeedItem> $items
     *
     * @return int the number of items written
     */
    public function write(XMLWriter $xml, iterable $items): int;
}
