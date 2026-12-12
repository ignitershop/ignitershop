<?php
/**
 * A product in a list: a framed card with a tall photo, a sticker for
 * made-to-order products, the name, the price and "Add to cart". A product
 * with one orderable variant goes to the cart in one click (htmx, a plain
 * form without JavaScript); one with a choice opens its page.
 *
 * @var IgniterShop\Shop\ViewModels\ProductCard $card
 * @var string                                  $sizes optional: the `sizes` of the photo, the width the card has at each
 *                                                     breakpoint. A caller sets it every time, as view variables stay
 *                                                     set for the next include; the default is the product grid.
 */
$sizes  = $sizes ?? '(min-width: 1280px) 380px, (min-width: 1024px) calc(33vw - 32px), 50vw';
$url    = url_to('shop-product', $card->slug);
$result = 'card-add-' . $card->id;
$action = 'inline-flex shrink-0 items-center whitespace-nowrap rounded-[4px] border-2 border-line px-3 py-1.5 text-xs caps transition-colors hover:border-control hover:bg-surface-muted';
?>
<li class="panel relative flex flex-col overflow-hidden">
    <?php if ($card->sticker() !== null): ?>
        <span class="sticker absolute top-3 left-2 z-10" data-card-sticker><?= esc($card->sticker()); ?></span>
    <?php endif; ?>
    <a href="<?= esc($url); ?>" tabindex="-1" aria-hidden="true" class="block border-b-2 border-line bg-surface-muted">
        <?php if ($card->image !== null): ?>
            <?= $this->setVar('image', $card->image)
            ->setVar('sizes', $sizes)
            ->setVar('eager', false)
            ->setVar('deferred', false)
            ->setVar('class', 'aspect-square w-full object-cover')
            ->include('IgniterShop\Shop\Views\Shop\_picture'); ?>
        <?php else: ?>
            <span class="placeholder-image block aspect-square w-full"></span>
        <?php endif; ?>
    </a>
    <div class="flex flex-1 flex-col p-3 sm:p-4">
        <h3 class="text-base leading-snug font-bold sm:text-lg">
            <a href="<?= esc($url); ?>" class="underline-offset-4 hover:underline"><?= $card->nameHtml(); // escaped, or by Highlight::toHtml() ?></a>
        </h3>
        <?php if ($card->snippetHtml() !== ''): ?>
            <p class="mt-1 line-clamp-2 hidden text-[0.8125rem] text-ink-muted sm:block"><?= $card->snippetHtml(); // escaped, or by Highlight::toHtml() ?></p>
        <?php endif; ?>
        <?php if ($card->availabilityNote() !== null): ?>
            <p class="mt-1 text-[0.8125rem] text-ink-muted" data-card-made-to-order><?= esc((string) $card->availabilityNote()); ?></p>
        <?php endif; ?>
        <?php if ($card->rating !== null && $card->rating->hasRatings()): ?>
            <div class="mt-1"><?= $this->setVar('rating', $card->rating)->setVar('ratingUrl', null)->include('IgniterShop\Shop\Views\Shop\_rating'); ?></div>
        <?php endif; ?>
        <div class="mt-auto flex flex-wrap items-end justify-between gap-x-3 gap-y-2 pt-3">
            <div class="text-lg sm:text-xl [&_strong]:whitespace-nowrap">
                <?= $this->setVar('price', $card->price)->setVar('priceFrom', $card->priceVaries)->include('IgniterShop\Shop\Views\Shop\_price'); ?>
            </div>
            <?php if ($card->quickVariantId !== null): ?>
                <form method="post" action="<?= esc(url_to('cart-add'), 'attr'); ?>" hx-post="<?= esc(url_to('cart-add'), 'attr'); ?>" hx-target="#<?= esc($result, 'attr'); ?>" hx-swap="innerHTML" data-card-add>
                    <?= csrf_field(); ?>
                    <input type="hidden" name="variant_id" value="<?= $card->quickVariantId; ?>">
                    <input type="hidden" name="quantity" value="1">
                    <button type="submit" class="<?= $action; ?>" aria-label="<?= esc(lang('Shop.card.add') . ': ' . $card->name, 'attr'); ?>"><?= esc(lang('Shop.card.add')); ?></button>
                </form>
            <?php else: ?>
                <a href="<?= esc($url); ?>" class="<?= $action; ?>" aria-label="<?= esc(lang('Shop.card.choose') . ': ' . $card->name, 'attr'); ?>"><?= esc(lang('Shop.card.choose')); ?></a>
            <?php endif; ?>
        </div>
        <div id="<?= esc($result, 'attr'); ?>" class="text-sm" aria-live="polite"></div>
    </div>
    <?php if (class_exists(\IgniterShop\Wishlist\Cells\WishlistButton::class)): ?>
        <?= view_cell('IgniterShop\Wishlist\Cells\WishlistButton::render', ['productId' => $card->id, 'name' => $card->name]); ?>
    <?php endif; ?>
</li>
