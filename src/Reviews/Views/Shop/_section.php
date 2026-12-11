<?php

/**
 * The reviews section of the product page (Cells\ProductReviews): the
 * average with the share of each star, how reviews are verified (EU
 * consumer law asks shops to say so), and the first page of reviews.
 *
 * @var IgniterShop\Reviews\Data\RatingSummary    $summary
 * @var list<IgniterShop\Reviews\Entities\Review> $reviews
 * @var int                                   $perPage
 * @var int                                   $productId
 * @var bool                                  $emailed whether buyers are e-mailed a review link
 * @var array<int, list<array{thumb: string, thumbWidth: int, thumbHeight: int, full: string}>> $photos review id => photos
 */
$locale = service('request')->getLocale();
?>
<section id="reviews" aria-labelledby="reviews-title" class="scroll-mt-36 border-b-2 border-line" data-reviews>
    <div class="container-shop grid gap-8 py-12 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-16 lg:py-16">
        <div class="self-start">
            <h2 id="reviews-title" class="font-display text-4xl leading-none lg:text-5xl"><?= esc(lang('Reviews.section.title')); ?></h2>
            <?php if ($summary->hasReviews()): ?>
                <div class="mt-6 flex items-end gap-4 lg:block">
                    <p class="font-display text-6xl leading-none"><?= esc($summary->rating()->formattedAverage($locale)); ?></p>
                    <div class="lg:mt-3 [&_svg]:size-5">
                        <?= view('IgniterShop\Reviews\Views\Shop\_stars', ['stars' => $summary->rating()->filledStars()], ['saveData' => false]); ?>
                        <p class="mt-1 text-sm text-ink-muted"><?= esc(lang('Reviews.section.count', [$summary->count])); ?></p>
                    </div>
                </div>
                <ul class="mt-6 max-w-sm space-y-1.5 text-sm">
                    <?php for ($stars = 5; $stars >= 1; $stars--): ?>
                        <li class="flex items-center gap-2">
                            <span class="w-3" aria-hidden="true"><?= $stars; ?></span>
                            <progress class="h-2 flex-1 appearance-none overflow-hidden rounded-full bg-control/25 [&::-moz-progress-bar]:bg-accent [&::-webkit-progress-bar]:bg-control/25 [&::-webkit-progress-value]:bg-accent" max="100" value="<?= $summary->percent($stars); ?>" aria-hidden="true"></progress>
                            <span class="sr-only"><?= esc(lang('Reviews.section.distribution', [$stars, $summary->percent($stars)])); ?></span>
                            <span class="w-10 text-right text-ink-muted" aria-hidden="true"><?= $summary->percent($stars); ?> %</span>
                        </li>
                    <?php endfor; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="min-w-0">
            <?php if ($summary->hasReviews()): ?>
                <div class="grid gap-4 xl:grid-cols-2">
                    <?= view('IgniterShop\Reviews\Views\Shop\_list', ['reviews' => $reviews, 'photos' => $photos, 'perPage' => $perPage, 'productId' => $productId, 'page' => 1], ['saveData' => false]); ?>
                </div>
            <?php else: ?>
                <div class="rounded-card border-2 border-dashed border-line px-6 py-10 text-center sm:px-10">
                    <span class="inline-flex text-control [&_svg]:size-7" aria-hidden="true"><?= str_repeat(icon('star'), 5); ?></span>
                    <p class="mt-4 font-display text-3xl leading-tight"><?= esc(lang('Reviews.section.empty')); ?></p>
                    <p class="mx-auto mt-3 max-w-md text-ink-muted"><?= esc(lang($emailed ? 'Reviews.section.emptyHint' : 'Reviews.section.emptyHintNoEmail')); ?></p>
                </div>
            <?php endif; ?>
            <p class="mt-6 max-w-prose text-sm text-ink-muted" data-reviews-verified><?= esc(lang($emailed ? 'Reviews.section.howVerified' : 'Reviews.section.howVerifiedNoEmail')); ?></p>
        </div>
    </div>
</section>
