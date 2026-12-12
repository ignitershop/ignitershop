<?php
/**
 * The products of a category: a bar with the filters and the sort, the
 * product grid and the pagination. Also returned alone for an htmx request
 * from the filters.
 *
 * @var IgniterShop\Shop\ViewModels\CategoryView    $category
 * @var string                                  $clearUrl
 * @var IgniterShop\Shop\ViewModels\ProductFilters  $filters
 * @var IgniterShop\Shop\ViewModels\SearchResults   $listing
 * @var string|null                             $nextUrl
 * @var IgniterShop\Shop\ViewModels\Pagination      $pagination
 * @var string|null                             $previousUrl
 * @var IgniterShop\Shop\Enums\ProductSort     $sort
 * @var array<string, string>                   $sortUrls
 */

use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Libraries\CategoryUrl;

$hasFacets = $listing->facets !== null && ($listing->facets->groups !== [] || $listing->facets->priceMin !== null || ! $filters->isEmpty());
?>
<div id="category-results">
    <?php if ($hasFacets || $listing->total > 0): ?>
        <div class="border-y-2 border-line">
            <div class="container-shop flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-4">
                <?php if ($hasFacets && $listing->facets !== null): ?>
                    <div aria-label="<?= esc(lang('Shop.search.filters'), 'attr'); ?>" role="region">
                        <?= $this->setVar('action', CategoryUrl::for($category))
                            ->setVar('hidden', $sort === ProductSort::default() ? [] : ['sort' => $sort->value])
                            ->setVar('target', 'category-results')
                            ->setVar('facets', $listing->facets)
                            ->include('IgniterShop\Shop\Views\Shop\_facets'); ?>
                    </div>
                <?php endif; ?>
                <?php if ($listing->total > 0): ?>
                    <details class="relative ml-auto text-sm" data-dropdown>
                        <summary class="cursor-pointer list-none font-bold"><?= esc(lang('Shop.category.sortBy', [$sort->label()])); ?> <span aria-hidden="true">▾</span></summary>
                        <nav aria-label="<?= esc(lang('Shop.category.sortLabel')); ?>" class="absolute top-full right-0 z-20 mt-2 min-w-52 rounded-card border-2 border-line bg-surface p-2 shadow-[4px_4px_0_var(--color-offset)]">
                            <ul>
                                <?php foreach (ProductSort::cases() as $option): ?>
                                    <li>
                                        <a href="<?= esc($sortUrls[$option->value]); ?>"
                                           class="block rounded-control px-3 py-2 hover:bg-surface-muted <?= $option === $sort ? 'font-bold' : ''; ?>"
                                           <?= $option === $sort ? 'aria-current="true"' : ''; ?>><?= esc($option->label()); ?></a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </nav>
                    </details>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <section aria-labelledby="category-products" class="container-shop py-10">
        <h2 id="category-products" class="sr-only"><?= esc(lang('Shop.category.products')); ?></h2>

        <?php if ($listing->hits === [] && ! $filters->isEmpty()): ?>
            <p class="text-ink-muted"><?= esc(lang('Shop.category.noMatch')); ?> <a href="<?= esc($clearUrl, 'attr'); ?>" class="link"><?= esc(lang('Shop.search.clear')); ?></a></p>
        <?php elseif ($listing->hits === []): ?>
            <div class="panel px-6 py-10 text-center">
                <p class="font-display text-2xl uppercase"><?= esc(lang('Shop.category.empty')); ?></p>
                <p class="mt-2 text-ink-muted"><?= esc(lang('Shop.category.emptyHint')); ?></p>
                <a href="<?= esc(url_to('home'), 'attr'); ?>" class="btn btn-primary mt-5"><?= esc(lang('Shop.category.emptyAction')); ?></a>
            </div>
        <?php else: ?>
            <ul class="grid grid-cols-2 gap-3 sm:gap-6 lg:grid-cols-3">
                <?php foreach ($listing->cards() as $card): ?>
                    <?= $this->setVar('card', $card)->setVar('sizes', '(min-width: 1280px) 380px, (min-width: 1024px) calc(33vw - 32px), 50vw')->include('IgniterShop\Shop\Views\Shop\_card'); ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($pagination->pageCount() > 1): ?>
            <nav aria-label="<?= esc(lang('Shop.category.pagination')); ?>" class="mt-10 flex items-center justify-center gap-6">
                <?php if ($previousUrl !== null): ?>
                    <a href="<?= esc($previousUrl); ?>" rel="prev" class="btn btn-secondary btn-sm">← <?= esc(lang('Shop.category.previous')); ?></a>
                <?php endif; ?>
                <span class="text-sm caps"><?= esc(lang('Shop.category.pageOf', [$pagination->page, $pagination->pageCount()])); ?></span>
                <?php if ($nextUrl !== null): ?>
                    <a href="<?= esc($nextUrl); ?>" rel="next" class="btn btn-secondary btn-sm"><?= esc(lang('Shop.category.next')); ?> →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
