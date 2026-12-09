<?php
/**
 * The row under the product: its parameters, the care instructions and
 * shipping and returns, side by side in framed columns. A column without
 * content is left out; without any the row is not shown. Made-to-measure
 * products add that they cannot be returned, and products with personalised
 * pieces that those cannot.
 *
 * @var IgniterShop\Shop\ViewModels\ProductView $product
 * @var string                              $deliveryNote Settings › Shop, may be empty
 */
$noReturn = match (true) {
    $product->isMadeToMeasure        => lang('Shop.product.noReturn'),
    $product->isPersonalizedOnly()   => lang('Shop.product.noReturnPersonalized'),
    $product->hasPersonalizedPieces() => lang('Shop.product.noReturnPersonalizable'),
    default                          => '',
};
$delivery = trim($deliveryNote . ' ' . $noReturn);
$columns  = ($product->specs !== [] ? 1 : 0) + ($product->careInstructions !== '' ? 1 : 0) + ($delivery !== '' ? 1 : 0);
$heading  = 'font-sans text-xs font-bold tracking-[0.12em] text-accent-ink uppercase';
$cell     = 'space-y-3 py-8 md:px-8 md:first:pl-0 md:last:pr-0 border-line border-t-2 first:border-t-0 md:border-t-0 md:border-l-2 md:first:border-l-0';
?>
<?php if ($columns > 0): ?>
    <div class="border-b-2 border-line" data-product-facts>
        <div class="container-shop grid <?= ['', 'md:grid-cols-1', 'md:grid-cols-2', 'md:grid-cols-3'][$columns]; ?>">
            <?php if ($product->specs !== []): ?>
                <section aria-labelledby="product-specs" class="<?= $cell; ?>" data-product-specs>
                    <h2 id="product-specs" class="<?= $heading; ?>"><?= esc(lang('Shop.product.specs')); ?></h2>
                    <dl class="space-y-1 text-sm">
                        <?php foreach ($product->specs as $spec): ?>
                            <div class="flex gap-2">
                                <?php if ($spec['name'] !== ''): ?>
                                    <dt class="text-ink-muted"><?= esc($spec['name']); ?>:</dt>
                                <?php endif; ?>
                                <dd><?= esc($spec['value']); ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endif; ?>
            <?php if ($product->careInstructions !== ''): ?>
                <section aria-labelledby="product-care" class="<?= $cell; ?>">
                    <h2 id="product-care" class="<?= $heading; ?>"><?= esc(lang('Shop.safety.care')); ?></h2>
                    <p class="text-sm leading-relaxed"><?= nl2br(esc($product->careInstructions)); ?></p>
                </section>
            <?php endif; ?>
            <?php if ($delivery !== ''): ?>
                <section aria-labelledby="product-delivery" class="<?= $cell; ?>" data-product-delivery>
                    <h2 id="product-delivery" class="<?= $heading; ?>"><?= esc(lang('Shop.product.delivery')); ?></h2>
                    <p class="text-sm leading-relaxed"><?= esc($delivery); ?></p>
                </section>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
