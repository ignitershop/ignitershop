<?php
/**
 * The order steps above the cart, the checkout and the order page right
 * after placing the order: Cart, Checkout, Confirmation. "Payment" sits
 * between the last two only while an online payment is still to be made
 * ($payment). Steps before the current one are done (✓, "done" for screen
 * readers); `'done'` marks them all done. Only the cart links back, and not
 * once everything is done (the cart is empty after the order).
 *
 * @var int|string $step the current step, 1 to the number of steps, or 'done' for all steps done
 * @var bool       $payment whether a payment step follows the checkout (an unpaid online payment)
 */
$items = [
    ['label' => lang('Cart.steps.cart'), 'url' => url_to('cart')],
    ['label' => lang('Cart.steps.checkout'), 'url' => null],
];

if ($payment ?? false) {
    $items[] = ['label' => lang('Cart.steps.payment'), 'url' => null];
}

$items[] = ['label' => lang('Cart.steps.confirmation'), 'url' => null];

$current = $step === 'done' ? count($items) + 1 : (int) $step;
?>
<nav aria-label="<?= esc(lang('Cart.steps.label'), 'attr'); ?>" class="flex justify-center" data-order-steps>
    <ol class="inline-flex overflow-hidden rounded-control border-2 border-line text-xs caps">
        <?php foreach ($items as $index => $item): ?>
            <?php $number = $index + 1; ?>
            <?php $done = $number < $current; ?>
            <li class="<?= $number > 1 ? 'border-l-2 border-line ' : ''; ?><?= $number === $current ? 'bg-accent text-on-accent' : ($done ? 'bg-sticker' : 'bg-surface text-ink-muted'); ?>">
                <?php if ($done && $item['url'] !== null && $current <= count($items)): ?>
                    <a href="<?= esc($item['url']); ?>" class="block px-4 py-2 hover:underline underline-offset-4"><?= esc($item['label']); ?> <span aria-hidden="true">✓</span><span class="sr-only">(<?= esc(lang('Cart.steps.done')); ?>)</span></a>
                <?php elseif ($done): ?>
                    <span class="block px-4 py-2"><?= esc($item['label']); ?> <span aria-hidden="true">✓</span><span class="sr-only">(<?= esc(lang('Cart.steps.done')); ?>)</span></span>
                <?php else: ?>
                    <span class="block px-4 py-2"<?= $number === $current ? ' aria-current="step"' : ''; ?>><?= esc($item['label']); ?><?php if ($number > $current): ?> <span class="sr-only">(<?= esc(lang('Cart.steps.todo')); ?>)</span><?php endif; ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
