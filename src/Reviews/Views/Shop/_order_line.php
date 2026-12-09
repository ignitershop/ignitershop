<?php

/**
 * One product of the order on its review page: the form, or the review
 * already written. htmx swaps the card after a submit.
 *
 * @var array{item: IgniterShop\Orders\Entities\OrderItem, productId: int, review: IgniterShop\Reviews\Entities\Review|null} $line
 * @var string                $action   the page's (signed) URL
 * @var string                $name     suggested author name
 * @var array<string, mixed>  $input    the submitted values after an error
 * @var array<string, string> $errors
 * @var bool                  $justSent the review was just stored
 * @var bool                  $live     ... and published at once
 * @var int                   $maxPhotos photos the review may have, 0 for none
 */
$item   = $line['item'];
$review = $line['review'];
$id     = 'review-' . (int) $item->id;
$value  = static fn (string $key, string $default = ''): string => is_scalar($input[$key] ?? null) ? (string) $input[$key] : $default;
$field  = 'mt-1 block w-full rounded-control border border-control bg-canvas px-3 py-2';
?>
<article id="<?= esc($id, 'attr'); ?>" class="rounded-card border border-control p-5" data-review-line>
    <h2 class="font-semibold"><?= esc($item->name); ?></h2>
    <?php if ($item->variant_label !== null && $item->variant_label !== ''): ?>
        <p class="text-sm text-ink-muted"><?= esc($item->variant_label); ?></p>
    <?php endif; ?>

    <?php if ($review !== null): ?>
        <?php if ($justSent): ?>
            <p role="status" class="mt-3 font-medium"><?= esc(lang($live ? 'Reviews.order.thanksLive' : 'Reviews.order.thanks')); ?></p>
        <?php endif; ?>
        <p class="mt-3 flex items-center gap-2 text-sm">
            <?= view('IgniterShop\Reviews\Views\Shop\_stars', ['stars' => $review->rating], ['saveData' => false]); ?>
            <span><?= esc(lang('Reviews.order.already')); ?> · <?= esc($review->status()->label()); ?></span>
        </p>
    <?php else: ?>
        <?php if ($errors !== []): ?>
            <div role="alert" class="alert mt-3">
                <ul class="list-disc pl-5">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= esc($action, 'attr'); ?>" class="mt-4 space-y-4" enctype="multipart/form-data"
              hx-post="<?= esc($action, 'attr'); ?>" hx-encoding="multipart/form-data" hx-target="#<?= esc($id, 'attr'); ?>" hx-swap="outerHTML">
            <?= csrf_field(); ?>
            <input type="hidden" name="order_item_id" value="<?= (int) $item->id; ?>">
            <fieldset>
                <legend class="text-sm font-medium"><?= esc(lang('Reviews.order.rating')); ?> *</legend>
                <div class="mt-1 flex flex-wrap gap-2">
                    <?php for ($stars = 5; $stars >= 1; $stars--): ?>
                        <label class="inline-flex cursor-pointer items-center gap-1 rounded-control border border-control px-3 py-1.5 has-[:checked]:border-accent has-[:checked]:bg-accent/10">
                            <input type="radio" class="sr-only" name="rating" value="<?= $stars; ?>" required<?= $value('rating') === (string) $stars ? ' checked' : ''; ?>>
                            <span aria-hidden="true"><?= $stars; ?> ★</span>
                            <span class="sr-only"><?= esc(lang('Reviews.stars', [$stars])); ?></span>
                        </label>
                    <?php endfor; ?>
                </div>
            </fieldset>
            <div>
                <label for="<?= esc($id, 'attr'); ?>-title" class="block text-sm font-medium"><?= esc(lang('Reviews.order.titleField')); ?></label>
                <input type="text" id="<?= esc($id, 'attr'); ?>-title" name="title" maxlength="120" value="<?= esc($value('title'), 'attr'); ?>" placeholder="<?= esc(lang('Reviews.order.placeholders.title'), 'attr'); ?>" class="<?= $field; ?>">
            </div>
            <div>
                <label for="<?= esc($id, 'attr'); ?>-body" class="block text-sm font-medium"><?= esc(lang('Reviews.order.body')); ?> *</label>
                <textarea id="<?= esc($id, 'attr'); ?>-body" name="body" rows="5" required minlength="10" maxlength="5000" aria-describedby="<?= esc($id, 'attr'); ?>-body-hint" placeholder="<?= esc(lang('Reviews.order.placeholders.body'), 'attr'); ?>" class="<?= $field; ?>"><?= esc($value('body')); ?></textarea>
                <p id="<?= esc($id, 'attr'); ?>-body-hint" class="mt-1 text-sm text-ink-muted"><?= esc(lang('Reviews.order.bodyHint')); ?></p>
            </div>
            <div>
                <label for="<?= esc($id, 'attr'); ?>-name" class="block text-sm font-medium"><?= esc(lang('Reviews.order.name')); ?> *</label>
                <input type="text" id="<?= esc($id, 'attr'); ?>-name" name="name" required maxlength="60" value="<?= esc($value('name', $name), 'attr'); ?>" aria-describedby="<?= esc($id, 'attr'); ?>-name-hint" placeholder="<?= esc(lang('Reviews.order.placeholders.name'), 'attr'); ?>" class="<?= $field; ?> sm:max-w-xs">
                <p id="<?= esc($id, 'attr'); ?>-name-hint" class="mt-1 text-sm text-ink-muted"><?= esc(lang('Reviews.order.nameHint')); ?></p>
            </div>
            <?php if ($maxPhotos > 0): ?>
                <div>
                    <label for="<?= esc($id, 'attr'); ?>-photos" class="block text-sm font-medium"><?= esc(lang('Reviews.order.photos')); ?></label>
                    <input type="file" id="<?= esc($id, 'attr'); ?>-photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"
                           aria-describedby="<?= esc($id, 'attr'); ?>-photos-hint"
                           class="mt-1 block w-full text-sm file:mr-3 file:rounded-control file:border-2 file:border-line file:bg-surface file:px-4 file:py-2 file:font-bold file:text-ink hover:file:border-control">
                    <p id="<?= esc($id, 'attr'); ?>-photos-hint" class="mt-1 text-sm text-ink-muted"><?= esc(lang('Reviews.order.photosHint', [$maxPhotos])); ?></p>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= esc(lang('Reviews.order.submit')); ?></button>
        </form>
    <?php endif; ?>
</article>
