<?php

/**
 * The full results page of the global search: what the command palette
 * shows, for a request without htmx (no JavaScript, a bookmark, the
 * "all results" link), with more results per group.
 *
 * @var string                                                          $query
 * @var array<string, list<IgniterShop\Admin\Data\AdminSearchResult>> $groups
 * @var bool                                                            $searchable
 * @var int                                                             $minLength
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Admin.search.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Admin.search.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <form method="get" action="<?= url_to('admin-search'); ?>" class="row g-2 mb-3" role="search">
            <div class="col-md-6">
                <input type="search" name="q" value="<?= esc($query, 'attr'); ?>" class="form-control"
                       placeholder="<?= esc(lang('Admin.search.placeholder'), 'attr'); ?>"
                       aria-label="<?= esc(lang('Admin.search.placeholder'), 'attr'); ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary"><?= icon('search'); ?><?= lang('Admin.search.submit'); ?></button>
            </div>
        </form>

        <?php if ($query !== '' && ! $searchable): ?>
            <p class="text-secondary"><?= esc(lang('Admin.search.tooShort', [$minLength])); ?></p>
        <?php elseif ($searchable && $groups === []): ?>
            <p class="text-secondary"><?= esc(lang('Admin.search.noResults', [$query])); ?></p>
        <?php endif; ?>

        <?php foreach ($groups as $group => $results): ?>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title"><?= esc($group); ?></h3></div>
                <div class="list-group list-group-flush">
                    <?php foreach ($results as $result): ?>
                        <a href="<?= esc($result->url, 'attr'); ?>" class="list-group-item list-group-item-action d-flex align-items-center gap-3">
                            <span class="text-secondary"><?= icon($result->icon); ?></span>
                            <span class="text-truncate">
                                <span class="d-block"><?= esc($result->title); ?></span>
                                <?php if ($result->subtitle !== ''): ?>
                                    <span class="d-block small text-secondary text-truncate"><?= esc($result->subtitle); ?></span>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?= $this->endSection(); ?>
