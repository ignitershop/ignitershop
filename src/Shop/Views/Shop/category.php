<?php
/**
 * @var IgniterShop\Shop\ViewModels\PageMeta $meta
 * @var IgniterShop\Shop\ViewModels\CategoryView        $category
 * @var list<array{label: string, url: string, current: bool}> $pills subcategories (or siblings) to switch to
 * @var IgniterShop\Shop\ViewModels\Breadcrumbs         $breadcrumbs
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $meta->title; ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
<?= $this->setVar('meta', $meta)->include('IgniterShop\Shop\Views\Shop\_meta'); ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main>
    <div class="container-shop grid items-end gap-6 pt-10 pb-8 lg:grid-cols-[1fr_22rem]">
        <div>
            <?= $this->setVar('breadcrumbs', $breadcrumbs)->include('IgniterShop\Shop\Views\Shop\_breadcrumbs'); ?>
            <h1 class="mt-4 text-5xl sm:text-6xl lg:text-7xl">
                <?= esc($category->name); ?>
                <?php if ($listing->total > 0): ?>
                    <span class="ml-2 inline-flex h-12 min-w-12 translate-y-[-0.4em] items-center justify-center rounded-full border-2 border-line px-3 align-middle text-2xl" data-category-count>
                        <span aria-hidden="true"><?= $listing->total; ?></span><span class="sr-only">(<?= esc(lang('Shop.category.productsCount', [$listing->total])); ?>)</span>
                    </span>
                <?php endif; ?>
            </h1>
            <?php if ($category->business): ?>
                <p class="mt-3 text-sm text-ink-muted"><?= esc(lang('Shop.price.netNote')); ?></p>
            <?php endif; ?>
        </div>
        <?php if ($category->description !== ''): ?>
            <div class="rich-text text-ink-muted"><?= $category->descriptionHtml(); ?></div>
        <?php endif; ?>
    </div>

    <?php if ($pills !== []): ?>
        <nav aria-label="<?= esc(lang('Shop.category.subcategories'), 'attr'); ?>" class="border-t-2 border-line" data-category-pills>
            <ul class="container-shop flex gap-2 overflow-x-auto py-4 [scrollbar-width:none]">
                <?php foreach ($pills as $pill): ?>
                    <li class="shrink-0">
                        <a href="<?= esc($pill['url']); ?>" class="inline-flex items-center rounded-full border-2 px-4 py-1.5 text-xs caps whitespace-nowrap transition-colors <?= $pill['current'] ? 'border-accent bg-accent text-on-accent' : 'border-line hover:border-control'; ?>"<?= $pill['current'] ? ' aria-current="page"' : ''; ?>><?= esc($pill['label']); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <?= $this->include('IgniterShop\Shop\Views\Shop\_category_results'); ?>
</main>
<?= $this->endSection(); ?>
