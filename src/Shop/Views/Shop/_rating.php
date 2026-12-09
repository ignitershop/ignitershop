<?php
/**
 * A product's published rating in one line: stars, the average and the
 * number of reviews ("★★★★★ 4.7 (23 reviews)"). The stars are decorative;
 * screen readers get the sentence.
 *
 * @var IgniterShop\Shop\ViewModels\ProductRating $rating
 * @var string|null                           $ratingUrl where the line links to (the reviews section), null for plain text
 */
$locale  = service('request')->getLocale();
$average = $rating->formattedAverage($locale);
$count   = lang('Shop.rating.count', [$rating->count]);
$tag     = $ratingUrl === null ? 'span' : 'a';
?>
<<?= $tag; ?> <?php if ($ratingUrl !== null): ?>href="<?= esc($ratingUrl, 'attr'); ?>" <?php endif; ?>class="inline-flex flex-wrap items-center gap-1.5 text-sm<?= $ratingUrl !== null ? ' hover:underline underline-offset-4' : ''; ?>" data-rating>
    <span class="flex text-accent-ink [&_svg]:size-4" aria-hidden="true">
        <?php for ($star = 1; $star <= IgniterShop\Shop\ViewModels\ProductRating::MAX; $star++): ?>
            <?= $star <= $rating->filledStars() ? icon('star', 'fill-current') : icon('star', 'text-control'); ?>
        <?php endfor; ?>
    </span>
    <span class="sr-only"><?= esc(lang('Shop.rating.average', [$average])); ?>,</span>
    <span class="font-medium" aria-hidden="true"><?= esc($average); ?></span>
    <span class="text-ink-muted">(<?= esc($count); ?>)</span>
</<?= $tag; ?>>
