<?php
/**
 * The saved products on the account dashboard.
 *
 * @var int $count number of products on the customer's wishlist
 */
?>
<section class="panel px-5 py-4" data-dashboard-wishlist>
    <h2 class="eyebrow"><?= esc(lang('Wishlist.page.title')); ?></h2>
    <p class="mt-2 text-lg font-bold"><?= esc(lang('Wishlist.account.saved', [$count])); ?></p>
    <a href="<?= esc(url_to('account-wishlist'), 'attr'); ?>" class="btn btn-secondary btn-sm mt-3"><?= esc(lang('Wishlist.account.show')); ?></a>
</section>
