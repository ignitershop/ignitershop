<?php
/**
 * The order steps above the cart and the checkout: Košík, Doručenie,
 * Platba. Steps before the current one are done (✓) and link back.
 *
 * @var int $step the current step, 1–3
 */
$steps = [
    1 => ['label' => lang('Cart.steps.cart'), 'url' => url_to('cart')],
    2 => ['label' => lang('Cart.steps.delivery'), 'url' => null],
    3 => ['label' => lang('Cart.steps.payment'), 'url' => null],
];
?>
<nav aria-label="<?= esc(lang('Cart.steps.label'), 'attr'); ?>" class="flex justify-center" data-order-steps>
    <ol class="inline-flex overflow-hidden rounded-control border-2 border-line text-xs caps">
        <?php foreach ($steps as $number => $item): ?>
            <?php $done = $number < $step; ?>
            <li class="<?= $number > 1 ? 'border-l-2 border-line ' : ''; ?><?= $number === $step ? 'bg-accent text-on-accent' : ($done ? 'bg-sticker' : 'bg-surface text-ink-muted'); ?>">
                <?php if ($done && $item['url'] !== null): ?>
                    <a href="<?= esc($item['url']); ?>" class="block px-4 py-2 hover:underline underline-offset-4"><?= esc($item['label']); ?> <span aria-hidden="true">✓</span></a>
                <?php else: ?>
                    <span class="block px-4 py-2"<?= $number === $step ? ' aria-current="step"' : ''; ?>><?= esc($item['label']); ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
