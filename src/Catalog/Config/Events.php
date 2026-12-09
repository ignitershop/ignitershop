<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Catalog\Entities\StockMovement;
use IgniterShop\Catalog\Libraries\ProductIndexer;
use IgniterShop\Search\Libraries\IndexQueue;

// Keep the search index fresh. Every change queues a reindex on the
// `search` queue; nothing is queued while no engine keeps an index
// (search.enabled is false, or search runs on the database). The
// nightly `search:reindex --fresh` catches anything these miss.

// A product, its variants, translations, images or categories changed.
Events::on('catalog.productChanged', static function (int $productId): void {
    (new IndexQueue())->entities(ProductIndexer::UID, [$productId]);
});

// Category and option value names and visibility live in every document
// that uses them: reindex the products.
Events::on('catalog.categoryChanged', static function (): void {
    (new IndexQueue())->full(ProductIndexer::UID);
});

Events::on('catalog.optionChanged', static function (): void {
    (new IndexQueue())->full(ProductIndexer::UID);
});

// Stock changed (an order, a cancellation, the admin, an import), which can
// flip `in_stock`. Every change goes through StockService.
Events::on('catalog.stockChanged', static function (?StockMovement $movement = null, int $productId = 0): void {
    if ($productId === 0) {
        return;
    }

    (new IndexQueue())->entities(ProductIndexer::UID, [$productId]);
});
