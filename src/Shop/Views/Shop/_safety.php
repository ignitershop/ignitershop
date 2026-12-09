<?php
/**
 * Product safety information required on every listing (GPSR,
 * Regulation 2023/988 art. 19): product identification, the manufacturer's
 * name, postal and e-mail address, and warnings. All of it plain text.
 *
 * @var IgniterShop\Shop\ViewModels\ProductView  $product
 * @var IgniterShop\Shop\ViewModels\Manufacturer $manufacturer
 */
$skus = $product->skus();
?>
<section aria-labelledby="product-safety" data-product-safety>
    <div class="container-shop grid gap-5 py-12 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-16 lg:py-16">
        <h2 id="product-safety" class="font-display text-3xl leading-none lg:text-4xl"><?= esc(lang('Shop.safety.title')); ?></h2>
        <dl class="grid gap-6 text-sm leading-relaxed sm:grid-cols-2 xl:grid-cols-3">
            <?php if ($skus !== []): ?>
                <div>
                    <dt class="caps text-xs text-accent-ink"><?= esc(lang('Shop.safety.identification')); ?></dt>
                    <dd class="mt-2 text-ink-muted"><?= esc($product->name); ?>, <?= esc(lang('Shop.safety.skus', [implode(', ', $skus)])); ?></dd>
                </div>
            <?php endif; ?>
            <div>
                <dt class="caps text-xs text-accent-ink"><?= esc(lang('Shop.safety.manufacturer')); ?></dt>
                <dd class="mt-2 text-ink-muted">
                    <address class="not-italic">
                        <?= esc($manufacturer->name); ?>
                        <?php foreach ($manufacturer->addressLines as $line): ?>
                            <br><?= esc($line); ?>
                        <?php endforeach; ?>
                        <?php if ($manufacturer->email !== ''): ?>
                            <br><a href="mailto:<?= esc($manufacturer->email); ?>" class="link"><?= esc($manufacturer->email); ?></a>
                        <?php endif; ?>
                    </address>
                </dd>
            </div>
            <?php if ($product->safetyInfo !== ''): ?>
                <div>
                    <dt class="caps text-xs text-accent-ink"><?= esc(lang('Shop.safety.warnings')); ?></dt>
                    <dd class="mt-2 text-ink-muted"><?= nl2br(esc($product->safetyInfo)); ?></dd>
                </div>
            <?php endif; ?>
        </dl>
    </div>
</section>
