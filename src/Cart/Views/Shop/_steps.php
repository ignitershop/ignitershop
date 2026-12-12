<?php
/**
 * The order steps above the cart, the checkout and the order page right
 * after placing the order: Cart, Checkout, Confirmation. "Payment" sits
 * between the last two only while an online payment is still to be made
 * ($payment). Steps before the current one are done (✓); a step past the
 * last one marks them all done. Only the cart links back.
 *
 * @var int  $step    the current step, 1 to the number of steps; one more marks all as done
 * @var bool $payment whether a payment step follows the checkout (an unpaid online payment)
 */
$items = [
    ['label' => lang('Cart.steps.cart'), 'url' => url_to('cart')],
    ['label' => lang('Cart.steps.checkout'), 'url' => null],
];

if ($payment ?? false) {
    $items[] = ['label' => lang('Cart.steps.payment'), 'url' => null];
}

$items[] = ['label' => lang('Cart.steps.confirmation'), 'url' => null];
?>
<nav aria-label="<?= esc(lang('Cart.steps.label'), 'attr'); ?>" class="flex justify-center" data-order-steps>
    <ol class="inline-flex overflow-hidden rounded-control border-2 border-line text-xs caps">
        <?php foreach ($items as $index => $item): ?>
            <?php $number = $index + 1; ?>
            <?php $done = $number < $step; ?>
            <li class="<?= $number > 1 ? 'border-l-2 border-line ' : ''; ?><?= $number === $step ? 'bg-accent text-on-accent' : ($done ? 'bg-sticker' : 'bg-surface text-ink-muted'); ?>">
                <?php if ($done && $item['url'] !== null): ?>
                    <a href="<?= esc($item['url']); ?>" class="block px-4 py-2 hover:underline underline-offset-4"><?= esc($item['label']); ?> <span aria-hidden="true">✓</span></a>
                <?php elseif ($done): ?>
                    <span class="block px-4 py-2"><?= esc($item['label']); ?> <span aria-hidden="true">✓</span></span>
                <?php else: ?>
                    <span class="block px-4 py-2"<?= $number === $step ? ' aria-current="step"' : ''; ?>><?= esc($item['label']); ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
