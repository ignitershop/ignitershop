<?php

/**
 * The row under the product after an offer was made (htmx answer).
 *
 * @var int    $productId
 * @var string $message
 * @var int    $discountId
 */
?>
<tr id="wishlist-offer-<?= $productId; ?>">
    <td colspan="8" class="p-3">
        <div class="alert alert-success mb-0" data-wishlist-offer-done>
            <?= esc($message); ?>
            <a href="<?= url_to('admin-discount-edit', $discountId); ?>" class="ms-2"><?= lang('Wishlist.offer.openDiscount'); ?></a>
        </div>
    </td>
</tr>
