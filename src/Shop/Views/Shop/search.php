<?php
/**
 * @var IgniterShop\Shop\ViewModels\PageMeta $meta
 * @var string                          $query
 * @var IgniterShop\Shop\Enums\SearchSort $sort
 */

use IgniterShop\Shop\Enums\SearchSort;

?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $meta->title; ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
    <meta name="robots" content="noindex, follow">
<?= $this->setVar('meta', $meta)->include('IgniterShop\Shop\Views\Shop\_meta'); ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-5xl space-y-8 px-4 py-8">
    <div class="space-y-4">
        <h1 class="text-4xl sm:text-5xl"><?= esc($query === '' ? lang('Shop.search.title') : lang('Shop.search.resultsFor', [$query])); ?></h1>
        <form method="get" action="<?= esc(url_to('search')); ?>" role="search" class="flex max-w-xl gap-2">
            <label for="search-page-query" class="sr-only"><?= esc(lang('Shop.search.label')); ?></label>
            <input type="search" id="search-page-query" name="q" value="<?= esc($query); ?>" maxlength="100"
                   placeholder="<?= esc(lang('Shop.search.placeholder')); ?>"
                   class="flex-1 rounded border border-stone-300 px-3 py-2">
            <?php if ($sort !== SearchSort::Relevance): ?>
                <input type="hidden" name="sort" value="<?= esc($sort->value); ?>">
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= esc(lang('Shop.search.submit')); ?></button>
        </form>
    </div>

    <?= $this->include('IgniterShop\Shop\Views\Shop\_search_results'); ?>
</main>
<?= $this->endSection(); ?>
