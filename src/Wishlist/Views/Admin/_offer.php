<?php

/**
 * The offer form in the row under the product (htmx answer).
 *
 * @var int $productId
 */
?>
<tr id="wishlist-offer-<?= $productId; ?>" class="bg-body-tertiary">
    <td colspan="8" class="p-3">
        <?= $this->setVar('inline', true)->include('IgniterShop\Wishlist\Views\Admin\_offer_form'); ?>
    </td>
</tr>
