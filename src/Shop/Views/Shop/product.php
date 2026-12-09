<?php
/**
 * @var IgniterShop\Shop\ViewModels\PageMeta     $meta
 * @var bool                                 $cartEnabled
 * @var IgniterShop\Shop\ViewModels\Breadcrumbs $breadcrumbs
 * @var IgniterShop\Shop\ViewModels\ProductView  $product
 * @var IgniterShop\Shop\ViewModels\Manufacturer $manufacturer
 * @var bool                                 $vatPayer
 * @var array<string, mixed>|null           $tierData  quantity prices for the live line, null without any
 * @var list<array<string, string>>          $documents public documents (IgniterShop\Shop\Views\Shop\_documents)
 * @var string                               $deliveryNote shipping and returns (Settings › Shop), may be empty
 */
$preselected = $product->preselectedVariantId();
$canOrder    = $cartEnabled && $preselected !== null;
// What the cells of the shop.product.* slots receive (docs/slots.md)
$context = $product->context();
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $meta->title; ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
<?= $this->setVar('meta', $meta)->include('IgniterShop\Shop\Views\Shop\_meta'); ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main>
    <div class="border-b-2 border-line">
    <div class="container-shop grid items-start<?= $product->images === [] ? '' : ' md:grid-cols-2'; ?>">
    <?php if ($product->images !== []): ?>
        <div class="py-6 md:sticky md:top-36 md:pr-8 lg:pr-12">
            <?= $this->setVar('images', $product->images)->include('IgniterShop\Shop\Views\Shop\_gallery'); ?>
        </div>
    <?php endif; ?>

    <div class="space-y-6 py-8<?= $product->images === [] ? '' : ' md:min-h-full md:border-l-2 md:border-line md:pl-8 lg:pl-12'; ?>">
    <?= $this->setVar('breadcrumbs', $breadcrumbs)->include('IgniterShop\Shop\Views\Shop\_breadcrumbs'); ?>
    <h1 class="text-5xl lg:text-6xl"><?= esc($product->name); ?></h1>
    <?php if ($product->rating !== null && $product->rating->hasRatings()): ?>
        <p class="-mt-4"><?= $this->setVar('rating', $product->rating)->setVar('ratingUrl', '#reviews')->include('IgniterShop\Shop\Views\Shop\_rating'); ?></p>
    <?php endif; ?>

    <?php if (class_exists(\IgniterShop\Wishlist\Cells\WishlistButton::class)): ?>
        <?= view_cell('IgniterShop\Wishlist\Cells\WishlistButton::render', ['productId' => $product->id, 'name' => $product->name, 'variantId' => $preselected, 'context' => 'page']); ?>
    <?php endif; ?>

    <?php if ($product->shortDescription !== ''): ?>
        <p class="text-lg leading-relaxed"><?= esc($product->shortDescription); ?></p>
    <?php endif; ?>

    <?php if ($product->isMadeToMeasure): ?>
        <p class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"><?= esc(lang('Shop.product.madeToMeasure')); ?></p>
    <?php endif; ?>

    <?php // Panels other domains and add-ons put above the buy box (a request form, a configurator) ?>
    <?= slot('shop.product.details', ['product' => $context]); ?>

    <?php
    // Variants that need personalisation (Availability::Personalized) are
    // never put into the cart: the cart button gives way to what the
    // shop.product.buy slot offers while such a variant is chosen (CSS,
    // .buy-form in resources/css/storefront.css)
    $singlePersonal = count($product->variants) === 1 && $product->variants[0]->personalized;
    ?>
    <form method="post" <?php if ($cartEnabled): ?>action="<?= esc(url_to('cart-add')); ?>"<?php endif; ?> class="buy-form space-y-4<?= $singlePersonal ? ' is-personalized' : ''; ?>"
        <?php if ($tierData !== null): ?>x-data="productTiers" data-tiers="<?= esc(json_encode($tierData, JSON_THROW_ON_ERROR), 'attr'); ?>" data-locale="<?= esc(service('request')->getLocale(), 'attr'); ?>"
        data-summary="<?= esc(lang($tierData['net'] ? 'Shop.tiers.summaryNet' : 'Shop.tiers.summary'), 'attr'); ?>" x-on:change="refresh()"<?php endif; ?>>
        <?= csrf_field(); ?>
        <fieldset class="space-y-4" <?= $canOrder ? '' : 'disabled'; ?>>
            <?php if ($product->pickerOption() !== null): ?>
                <?= $this->setVar('option', $product->pickerOption())->setVar('preselected', $preselected)->include('IgniterShop\Shop\Views\Shop\_variant_picker'); ?>
            <?php elseif ($product->hasChoice()): ?>
                <fieldset>
                    <legend class="font-medium"><?= esc(lang('Shop.product.variant')); ?></legend>
                    <ul class="mt-2 space-y-2">
                        <?php foreach ($product->variants as $variant): ?>
                            <li class="rounded-control border-2 border-line bg-surface p-3 has-checked:border-accent">
                                <label class="flex flex-wrap items-start gap-3">
                                    <input type="radio" name="variant_id" value="<?= esc((string) $variant->id); ?>"
                                        <?= $variant->id === $preselected ? 'checked' : ''; ?>
                                        <?= $variant->stock->isPurchasable() ? '' : 'disabled'; ?>
                                        <?= $variant->personalized ? 'data-personalized' : ''; ?>
                                        class="mt-1">
                                    <span class="grow">
                                        <span class="block font-medium"><?= esc($variant->label); ?></span>
                                        <span class="block text-sm text-stone-600"><?= esc($variant->stockLabel()); ?></span>
                                    </span>
                                    <span><?= $this->setVar('price', $variant->price)->setVar('priceFrom', false)->include('IgniterShop\Shop\Views\Shop\_price'); ?></span>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </fieldset>
            <?php elseif ($product->variants !== []): ?>
                <?php $variant = $product->variants[0]; ?>
                <input type="hidden" name="variant_id" value="<?= esc((string) $variant->id); ?>">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="price-lg"><?= $this->setVar('price', $variant->price)->setVar('priceFrom', false)->include('IgniterShop\Shop\Views\Shop\_price'); ?></div>
                    <span class="pill"><?= esc($variant->stockLabel()); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($vatPayer): ?>
                <p class="text-sm text-stone-600" data-vat-included><?= esc(lang('Shop.price.vatIncluded')); ?></p>
            <?php endif; ?>

            <?php if ($tierData !== null): ?>
                <?= $this->setVar('chooses', $product->hasChoice() && ! $product->hasOnePrice())->include('IgniterShop\Shop\Views\Shop\_tiers'); ?>
            <?php endif; ?>

            <div class="buy-cart flex flex-wrap items-stretch gap-3 pt-2">
                <div class="flex items-stretch overflow-hidden rounded-control border-2 border-line bg-surface" x-data="qtyStepper">
                    <button type="button" class="inline-flex w-10 items-center justify-center text-lg font-bold hover:bg-surface-muted" hidden x-bind:hidden="!ready" x-on:click="dec()" aria-label="<?= esc(lang('Shop.product.decrease'), 'attr'); ?>">−</button>
                    <label for="quantity" class="sr-only"><?= esc(lang('Shop.product.quantity')); ?></label>
                    <input type="number" id="quantity" name="quantity" value="1" min="1" max="<?= IgniterShop\Cart\Libraries\StockPolicy::MAX_QUANTITY; ?>" step="1" inputmode="numeric" x-ref="input" class="w-14 bg-transparent py-3 text-center font-bold [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none"<?= $tierData !== null ? ' x-model.number="quantity"' : ''; ?>>
                    <button type="button" class="inline-flex w-10 items-center justify-center text-lg font-bold hover:bg-surface-muted" hidden x-bind:hidden="!ready" x-on:click="inc()" aria-label="<?= esc(lang('Shop.product.increase'), 'attr'); ?>">+</button>
                </div>
                <button type="submit" class="btn btn-primary flex-1 py-4 text-lg"><?= esc(lang('Shop.product.addToCart')); ?></button>
            </div>
            <?php if ($product->hasPersonalizedVariants()): ?>
                <?php $personalize = slot('shop.product.buy', ['product' => $context]); ?>
                <div class="buy-personalize space-y-3 pt-2" data-buy-personalize>
                    <?php if ($personalize !== ''): ?>
                        <?= $personalize; ?>
                    <?php else: ?>
                        <p class="text-sm text-ink-muted" data-personalize-unavailable><?= esc(lang('Shop.product.personalizeUnavailable')); ?></p>
                    <?php endif; ?>
                    <?php // Shown with the personalised variant only (storefront.css), so it never speaks about the standard ones ?>
                    <p class="flex gap-2 text-sm text-ink-muted" data-no-withdrawal><?= icon('info-circle', 'mt-0.5 size-4 shrink-0'); ?><span><?= esc(lang('Shop.product.personalizedNoWithdrawal')); ?></span></p>
                </div>
            <?php endif; ?>
        </fieldset>
        <?php if (! $cartEnabled): ?>
            <p class="text-sm text-stone-600"><?= esc(lang('Shop.product.cartSoon')); ?></p>
        <?php elseif ($preselected === null): ?>
            <p class="text-sm text-stone-600"><?= esc(lang('Shop.product.unavailable')); ?></p>
        <?php endif; ?>
    </form>
    </div>
    </div>
    </div>

    <?= $this->setVar('deliveryNote', $deliveryNote)->include('IgniterShop\Shop\Views\Shop\_product_facts'); ?>

    <?php // Sections other domains and add-ons add under the facts row ?>
    <?= slot('shop.product.facts', ['product' => $context]); ?>

    <?php // Each section below: its title on the left, the content on the right ?>
    <?php if ($product->description !== ''): ?>
        <section aria-labelledby="product-description" class="border-b-2 border-line" data-product-description>
            <div class="container-shop grid gap-5 py-12 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-16 lg:py-16">
                <h2 id="product-description" class="self-start font-display text-4xl leading-none lg:text-5xl"><?= esc(lang('Shop.product.description')); ?></h2>
                <div class="rich-text max-w-prose text-lg leading-relaxed text-ink"><?= $product->descriptionHtml(); ?></div>
            </div>
        </section>
    <?php endif; ?>

    <?php if (class_exists(\IgniterShop\Reviews\Cells\ProductReviews::class)): ?>
        <?= view_cell('IgniterShop\Reviews\Cells\ProductReviews::section', ['productId' => $product->id, 'rating' => $product->rating]); ?>
    <?php endif; ?>

    <?php if ($documents !== []): ?>
        <div class="border-b-2 border-line">
            <div class="container-shop py-12 lg:py-16">
                <?= $this->setVar('documents', $documents)->include('IgniterShop\Shop\Views\Shop\_documents'); ?>
            </div>
        </div>
    <?php endif; ?>

    <?= $this->setVar('manufacturer', $manufacturer)->include('IgniterShop\Shop\Views\Shop\_safety'); ?>
</main>
<?= $this->endSection(); ?>
