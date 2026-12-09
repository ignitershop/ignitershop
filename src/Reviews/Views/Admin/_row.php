<?php

/**
 * One review in the moderation list; htmx replaces it after an action.
 *
 * @var IgniterShop\Reviews\Entities\Review $review with product_name
 * @var list<array{thumb: string, thumbWidth: int, thumbHeight: int, full: string}> $photos the customer's photos (ReviewPhotoViews)
 */
$id     = 'review-row-' . (int) $review->id;
$target = ['hx-target' => '#' . $id, 'hx-swap' => 'outerHTML'];
$attrs  = static fn (array $attributes): string => implode(' ', array_map(static fn (string $key, string $value): string => $key . '="' . esc($value, 'attr') . '"', array_keys($attributes), $attributes));
?>
<div class="list-group-item" id="<?= esc($id, 'attr'); ?>" data-review-row>
    <div class="row g-3">
        <div class="col-md-8">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="text-warning" role="img" aria-label="<?= esc(lang('Reviews.stars', [$review->rating]), 'attr'); ?>" title="<?= esc(lang('Reviews.stars', [$review->rating]), 'attr'); ?>"><?= str_repeat('★', $review->rating) . str_repeat('☆', 5 - $review->rating); ?></span>
                <span class="badge <?= $review->status()->badge(); ?>"><?= esc($review->status()->label()); ?></span>
                <strong><?= esc((string) ($review->product_name ?? '')); ?></strong>
                <?php if ($review->variant_label !== null && $review->variant_label !== ''): ?>
                    <span class="text-secondary small"><?= esc($review->variant_label); ?></span>
                <?php endif; ?>
            </div>
            <?php if ($review->hasTitle()): ?>
                <div class="fw-bold mt-2"><?= esc((string) $review->title); ?></div>
            <?php endif; ?>
            <p class="mt-1 mb-1 review-body"><?= esc($review->body); ?></p>
            <?php if ($photos !== []): ?>
                <div class="d-flex flex-wrap gap-2 my-2" data-review-photos>
                    <?php foreach ($photos as $index => $photo): ?>
                        <a href="<?= esc($photo['full'], 'attr'); ?>" hx-boost="false" data-lightbox="admin-review-<?= (int) $review->id; ?>"
                           aria-label="<?= esc(lang('Reviews.section.photoOpen', [$index + 1, $review->author_name]), 'attr'); ?>">
                            <img src="<?= esc($photo['thumb'], 'attr'); ?>" width="64" height="64" alt="" loading="lazy" class="rounded border object-fit-cover">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="text-secondary small"><?= esc($review->author_name); ?> · <?= esc((string) $review->created_at?->toLocalizedString(lang('App.formats.dateTime'))); ?><?= $review->isVerifiedPurchase() ? ' · ' . esc(lang('Reviews.verified')) : ''; ?></div>
            <details class="mt-2"<?= $review->hasReply() ? ' open' : ''; ?>>
                <summary class="text-secondary small"><?= lang('Reviews.admin.replyLabel'); ?></summary>
                <form method="post" action="<?= url_to('admin-review-reply', $review->id); ?>" class="mt-2" hx-post="<?= url_to('admin-review-reply', $review->id); ?>" <?= $attrs($target); ?>>
                    <?= csrf_field(); ?>
                    <textarea class="form-control" name="reply" rows="3" placeholder="<?= esc(lang('Reviews.admin.placeholders.reply'), 'attr'); ?>" aria-label="<?= esc(lang('Reviews.admin.replyLabel'), 'attr'); ?>"><?= esc((string) $review->reply); ?></textarea>
                    <button type="submit" class="btn btn-sm mt-2"><?= lang('Reviews.admin.replySave'); ?></button>
                </form>
            </details>
        </div>
        <div class="col-md-4 d-flex flex-wrap align-items-start justify-content-md-end gap-2">
            <?php if (! $review->isApproved()): ?>
                <form method="post" action="<?= url_to('admin-review-approve', $review->id); ?>" hx-post="<?= url_to('admin-review-approve', $review->id); ?>" <?= $attrs($target); ?>>
                    <?= csrf_field(); ?>
                    <button type="submit" class="btn btn-sm btn-success"><?= icon('check'); ?><?= lang('Reviews.admin.approve'); ?></button>
                </form>
            <?php endif; ?>
            <?php if ($review->status() !== IgniterShop\Reviews\Enums\ReviewStatus::Rejected): ?>
                <form method="post" action="<?= url_to('admin-review-reject', $review->id); ?>" hx-post="<?= url_to('admin-review-reject', $review->id); ?>" <?= $attrs($target); ?>>
                    <?= csrf_field(); ?>
                    <button type="submit" class="btn btn-sm"><?= icon('x'); ?><?= lang('Reviews.admin.reject'); ?></button>
                </form>
            <?php endif; ?>
            <form method="post" action="<?= url_to('admin-review-delete', $review->id); ?>" hx-post="<?= url_to('admin-review-delete', $review->id); ?>" <?= $attrs($target); ?>
                  hx-confirm="<?= esc(lang('Reviews.admin.deleteConfirm'), 'attr'); ?>">
                <?= csrf_field(); ?>
                <button type="submit" class="btn btn-sm btn-ghost-danger"><?= icon('trash'); ?><?= lang('Reviews.admin.delete'); ?></button>
            </form>
        </div>
    </div>
</div>
