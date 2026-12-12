<?php
/**
 * The results part of the search page: facets, sort, products and
 * pagination. Also returned alone for an htmx request (filters).
 *
 * @var string                                 $clearUrl
 * @var IgniterShop\Shop\ViewModels\ProductFilters  $filters
 * @var int                                    $minLength
 * @var string|null                            $nextUrl
 * @var IgniterShop\Shop\ViewModels\Pagination      $pagination
 * @var string|null                            $previousUrl
 * @var string                                 $query
 * @var IgniterShop\Shop\ViewModels\SearchResults   $results
 * @var IgniterShop\Shop\Enums\SearchSort      $shownSort the order marked as current
 * @var IgniterShop\Shop\Enums\SearchSort      $sort
 * @var array<string, string>                  $sortUrls  sort value => URL, the orders offered
 * @var bool                                   $tooShort
 */

use IgniterShop\Shop\Enums\SearchSort;

?>
<div id="search-results" class="space-y-8">
    <?php if ($results->facets !== null): ?>
        <div class="border-y-2 border-line py-4" role="region" aria-label="<?= esc(lang('Shop.search.filters')); ?>">
            <?= $this->setVar('action', url_to('search'))
                ->setVar('hidden', ['q' => $query] + ($sort === SearchSort::Relevance ? [] : ['sort' => $sort->value]))
                ->setVar('target', 'search-results')
                ->setVar('facets', $results->facets)
                ->include('IgniterShop\Shop\Views\Shop\_facets'); ?>
        </div>
    <?php endif; ?>

    <section aria-labelledby="search-results-title">
        <h2 id="search-results-title" class="sr-only"><?= esc(lang('Shop.search.results')); ?></h2>

        <?php if ($tooShort): ?>
            <p class="text-stone-600"><?= esc(lang('Shop.search.tooShort', [$minLength])); ?></p>
        <?php elseif ($results->hits === []): ?>
            <p class="text-stone-600"><?= esc($query === '' ? lang('Shop.search.none') : lang('Shop.search.empty', [$query])); ?></p>
        <?php else: ?>
            <div class="flex flex-wrap items-baseline justify-between gap-4">
                <p class="text-sm text-stone-600" aria-live="polite"><?= esc(lang('Shop.search.count', [$results->total])); ?></p>
                <nav aria-label="<?= esc(lang('Shop.category.sortLabel')); ?>">
                    <ul class="flex flex-wrap gap-3 text-sm">
                        <?php foreach ($sortUrls as $value => $url): ?>
                            <li>
                                <a href="<?= esc($url); ?>"
                                   class="underline-offset-4 hover:underline <?= $value === $shownSort->value ? 'font-semibold underline' : ''; ?>"
                                   <?= $value === $shownSort->value ? 'aria-current="true"' : ''; ?>><?= esc(SearchSort::from($value)->label()); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </div>

            <ul class="mt-3 grid grid-cols-2 gap-3 sm:gap-6 lg:grid-cols-3">
                <?php foreach ($results->hits as $hit): ?>
                    <?= $this->setVar('card', $hit->card)->setVar('sizes', '(min-width: 1024px) 320px, 50vw')->include('IgniterShop\Shop\Views\Shop\_card'); ?>
                <?php endforeach; ?>
            </ul>

            <?php if ($pagination->pageCount() > 1): ?>
                <nav aria-label="<?= esc(lang('Shop.category.pagination')); ?>" class="mt-6 flex items-center gap-4">
                    <?php if ($previousUrl !== null): ?>
                        <a href="<?= esc($previousUrl); ?>" rel="prev" class="underline"><?= esc(lang('Shop.category.previous')); ?></a>
                    <?php endif; ?>
                    <span><?= esc(lang('Shop.category.pageOf', [$pagination->page, $pagination->pageCount()])); ?></span>
                    <?php if ($nextUrl !== null): ?>
                        <a href="<?= esc($nextUrl); ?>" rel="next" class="underline"><?= esc(lang('Shop.category.next')); ?></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
