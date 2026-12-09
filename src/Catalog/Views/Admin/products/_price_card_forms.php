<?php

use IgniterShop\Catalog\Entities\ProductVariant;

/**
 * The forms of the "Price and stock" card (_price_card). The card sits
 * inside the product form and forms cannot nest, so these stay outside it,
 * empty, and the card's fields point at them with the form attribute.
 * Each one swaps the card; without JavaScript they post and come back to
 * the product page.
 *
 * @var int            $productId
 * @var ProductVariant $variant   the product's only variant
 */
$priceUrl = url_to('admin-catalog-product-price', $productId);
$stockUrl = url_to('admin-catalog-stock-adjust', $variant->id);
?>
<form id="product-price-form" method="post" action="<?= $priceUrl; ?>" hidden
      hx-post="<?= $priceUrl; ?>" hx-target="#product-price-card" hx-swap="outerHTML">
    <?= csrf_field(); ?>
</form>
<form id="product-stock-form" method="post" action="<?= $stockUrl; ?>" hidden
      hx-post="<?= $stockUrl; ?>" hx-target="#product-price-card" hx-swap="outerHTML">
    <?= csrf_field(); ?>
    <input type="hidden" name="context" value="product">
</form>
