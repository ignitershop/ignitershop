<?php

/**
 * Results of the global search inside the command palette, grouped. The
 * options are links, so opening one is a normal boosted navigation.
 *
 * @var string                                                          $query
 * @var array<string, list<IgniterShop\Admin\Data\AdminSearchResult>> $groups
 */
$groupIndex = 0;
?>
<?php foreach ($groups as $group => $results): ?>
    <?php $groupIndex++; ?>
    <div role="group" aria-labelledby="command-palette-group-<?= $groupIndex; ?>">
        <div class="command-palette-heading" id="command-palette-group-<?= $groupIndex; ?>" role="presentation"><?= esc($group); ?></div>
        <?php foreach ($results as $index => $result): ?>
            <a href="<?= esc($result->url, 'attr'); ?>" class="command-palette-item" role="option" aria-selected="false" tabindex="-1"
               id="command-palette-result-<?= $groupIndex; ?>-<?= $index; ?>">
                <span class="command-palette-icon"><?= icon($result->icon); ?></span>
                <span class="command-palette-text">
                    <span class="command-palette-title"><?= esc($result->title); ?></span>
                    <?php if ($result->subtitle !== ''): ?>
                        <span class="command-palette-subtitle"><?= esc($result->subtitle); ?></span>
                    <?php endif; ?>
                </span>
                <span class="command-palette-enter" aria-hidden="true"><?= icon('corner-down-left'); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
<?php if ($groups !== []): ?>
    <div role="group" aria-label="<?= esc(lang('Admin.search.showAll', [$query]), 'attr'); ?>">
        <a href="<?= esc(url_to('admin-search') . '?' . http_build_query(['q' => $query]), 'attr'); ?>" class="command-palette-item command-palette-all" role="option" aria-selected="false" tabindex="-1"
           id="command-palette-result-all">
            <span class="command-palette-icon"><?= icon('list-search'); ?></span>
            <span class="command-palette-text"><span class="command-palette-title"><?= esc(lang('Admin.search.showAll', [$query])); ?></span></span>
            <span class="command-palette-enter" aria-hidden="true"><?= icon('corner-down-left'); ?></span>
        </a>
    </div>
<?php endif; ?>
