<?php

/**
 * The steps of the order (received, paid, being prepared, shipped), the
 * current one highlighted.
 *
 * @var list<array{key: string, label: string, state: 'current'|'done'|'todo'}> $steps
 */
?>
<ol class="mt-6 grid grid-cols-4 gap-2 text-center text-xs sm:text-sm" aria-label="<?= esc(lang('Orders.shop.progress'), 'attr'); ?>" data-order-progress>
    <?php foreach ($steps as $step) : ?>
        <li data-step="<?= esc($step['key'], 'attr'); ?>" data-state="<?= esc($step['state'], 'attr'); ?>"<?= $step['state'] === 'current' ? ' aria-current="step"' : ''; ?>
            class="<?= $step['state'] === 'todo' ? 'text-ink-muted' : 'text-ink'; ?><?= $step['state'] === 'current' ? ' font-bold' : ''; ?>">
            <div class="mb-1.5 h-1 rounded-full <?= $step['state'] === 'todo' ? 'bg-line' : 'bg-accent'; ?>"></div>
            <?= esc($step['label']); ?>
            <?php if ($step['state'] === 'done') : ?>
                <span aria-hidden="true">✓</span><span class="sr-only">(<?= esc(lang('Orders.shop.stepDone')); ?>)</span>
            <?php elseif ($step['state'] === 'todo') : ?>
                <span class="sr-only">(<?= esc(lang('Orders.shop.stepTodo')); ?>)</span>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
