<?php

use IgniterShop\Catalog\Libraries\Money;

/**
 * Refund through the payment gateway the order was paid with.
 *
 * @var array{payment: \IgniterShop\Orders\Entities\PaymentTransaction, refundable: int, suggested: int}|null $refund
 * @var string                                                                                              $refundUrl
 * @var array{items: int, shipping: int, total: int}|null                                                   $amounts   withdrawals only
 */
?>
<?php if ($refund !== null): ?>
    <div class="card mt-3" data-gateway-refund>
        <div class="card-header"><h3 class="card-title"><?= lang('Returns.refund.title'); ?></h3></div>
        <form method="post" action="<?= esc($refundUrl, 'attr'); ?>" class="card-body">
            <?= csrf_field(); ?>
            <p class="text-secondary small"><?= esc(lang('Returns.refund.help', [format_money($refund['refundable']), (string) $refund['payment']->external_id])); ?></p>
            <?php if (($amounts ?? null) !== null && $amounts['shipping'] > 0) : ?>
                <p class="small" data-refund-breakdown><?= esc(lang('Returns.refund.breakdown', [format_money($amounts['items']), format_money($amounts['shipping'])])); ?></p>
            <?php endif; ?>
            <label class="form-label" for="gateway-refund-amount"><?= lang('Returns.refund.amount'); ?> (<?= esc(currency_symbol()); ?>)</label>
            <input type="text" inputmode="decimal" class="form-control" id="gateway-refund-amount" name="amount" value="<?= esc(Money::toEuros($refund['suggested']), 'attr'); ?>" maxlength="12" required>
            <label class="form-check mt-2">
                <input type="checkbox" class="form-check-input" name="confirm" value="1" required>
                <span class="form-check-label"><?= lang('Returns.refund.confirm'); ?></span>
            </label>
            <button type="submit" class="btn btn-danger mt-2"><?= lang('Returns.refund.submit'); ?></button>
        </form>
    </div>
<?php endif; ?>
