<?php

/**
 * Published reviews of a product, newest first, and the "show more" button
 * that htmx replaces with the next page. One more review than shown is
 * loaded to know whether there is a next page.
 *
 * @var list<IgniterShop\Reviews\Entities\Review> $reviews
 * @var array<int, list<array{thumb: string, thumbWidth: int, thumbHeight: int, full: string}>> $photos review id => photos (ReviewPhotoViews)
 * @var int                                   $perPage
 * @var int                                   $productId
 * @var int                                   $page
 */
$hasMore = count($reviews) > $perPage;
$shown   = array_slice($reviews, 0, $perPage);
$locale  = service('request')->getLocale();
?>
<?php foreach ($shown as $review): ?>
    <article class="flex flex-col rounded-card border-2 border-line bg-surface p-5 shadow-[4px_4px_0_var(--color-offset)] sm:p-6" data-review>
        <div class="flex items-center justify-between gap-3">
            <?= view('IgniterShop\Reviews\Views\Shop\_stars', ['stars' => $review->rating], ['saveData' => false]); ?>
            <time class="text-sm text-ink-muted" datetime="<?= esc((string) $review->created_at?->format('Y-m-d'), 'attr'); ?>"><?= esc((string) $review->created_at?->toLocalizedString(lang('App.formats.date'))); ?></time>
        </div>
        <?php if ($review->hasTitle()): ?>
            <h3 class="mt-3 text-lg font-bold"><?= esc((string) $review->title); ?></h3>
        <?php endif; ?>
        <p class="mt-2 grow leading-relaxed whitespace-pre-line"><?= esc($review->body); ?></p>
        <?php if (($photos[(int) $review->id] ?? []) !== []): ?>
            <ul class="mt-4 flex flex-wrap gap-2" aria-label="<?= esc(lang('Reviews.section.photos', [$review->author_name]), 'attr'); ?>" data-review-photos>
                <?php foreach ($photos[(int) $review->id] as $index => $photo): ?>
                    <li>
                        <a href="<?= esc($photo['full'], 'attr'); ?>" hx-boost="false" data-lightbox="review-<?= (int) $review->id; ?>"
                           data-caption="<?= esc(lang('Reviews.section.photoOf', [$review->author_name]), 'attr'); ?>"
                           aria-label="<?= esc(lang('Reviews.section.photoOpen', [$index + 1, $review->author_name]), 'attr'); ?>"
                           class="block overflow-hidden rounded-[10px] border-2 border-line transition hover:border-control focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">
                            <img src="<?= esc($photo['thumb'], 'attr'); ?>" width="<?= $photo['thumbWidth']; ?>" height="<?= $photo['thumbHeight']; ?>" alt="" loading="lazy" decoding="async" class="size-20 object-cover">
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 border-t-2 border-line pt-3 text-sm">
            <span class="font-bold"><?= esc($review->author_name); ?></span>
            <?php if ($review->isVerifiedPurchase()): ?>
                <span class="inline-flex items-center gap-1 text-accent-ink [&_svg]:size-4"><?= icon('rosette-discount-check'); ?><?= esc(lang('Reviews.verified')); ?></span>
            <?php endif; ?>
        </p>
        <?php if ($review->variant_label !== null && $review->variant_label !== ''): ?>
            <p class="mt-1 text-sm text-ink-muted"><?= esc(lang('Reviews.section.variant', [$review->variant_label])); ?></p>
        <?php endif; ?>
        <?php if ($review->hasReply()): ?>
            <div class="mt-3 border-l-2 border-accent pl-4">
                <p class="text-sm font-semibold"><?= esc(lang('Reviews.reply')); ?></p>
                <p class="mt-1 whitespace-pre-line text-sm"><?= esc((string) $review->reply); ?></p>
            </div>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if ($hasMore): ?>
    <div class="pt-2 xl:col-span-2" id="reviews-more">
        <button type="button" class="btn btn-secondary"
                hx-get="<?= esc(url_to('reviews-more', $productId) . '?page=' . ($page + 1), 'attr'); ?>"
                hx-target="#reviews-more" hx-swap="outerHTML"><?= esc(lang('Reviews.section.more')); ?></button>
    </div>
<?php endif; ?>
