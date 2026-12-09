<?php

/**
 * A fixed number of stars, decorative; the sentence is for screen readers.
 *
 * @var int $stars 1 to 5
 */
?>
<span class="inline-flex text-accent-ink [&_svg]:size-4" aria-hidden="true">
    <?php for ($star = 1; $star <= 5; $star++): ?>
        <?= $star <= $stars ? icon('star', 'fill-current') : icon('star', 'text-control'); ?>
    <?php endfor; ?>
</span>
<span class="sr-only"><?= esc(lang('Reviews.stars', [$stars])); ?></span>
