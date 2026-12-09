<?php

/**
 * One feed: a row with its URL, last run and the regenerate button, and
 * below it the variants it skipped. A <tbody> of its own, so htmx swaps
 * both rows after a regeneration.
 *
 * @var array{id: string, name: string, enabled: bool, url: string, protected: bool, run: \IgniterShop\Feeds\Data\FeedRun|null} $feed
 */
$run = $feed['run'];
?>
<tbody id="feed-<?= esc($feed['id'], 'attr'); ?>">
<tr>
    <td>
        <div class="fw-medium"><?= esc($feed['name']); ?></div>
        <div class="small">
            <?php if ($feed['enabled']) : ?>
                <span class="badge bg-success-lt"><?= lang('Feeds.admin.enabled'); ?></span>
            <?php else : ?>
                <span class="badge bg-secondary-lt"><?= lang('Feeds.admin.disabled'); ?></span>
            <?php endif; ?>
            <?php if ($feed['protected']) : ?>
                <span class="badge bg-azure-lt"><?= icon('lock'); ?><?= lang('Feeds.admin.protected'); ?></span>
            <?php endif; ?>
        </div>
    </td>
    <td>
        <?php if ($feed['enabled']) : ?>
            <div class="input-group input-group-sm" x-data="copyText"
                 data-copy="<?= esc(lang('Feeds.admin.copy'), 'attr'); ?>" data-copied="<?= esc(lang('Feeds.admin.copied'), 'attr'); ?>">
                <input type="text" class="form-control font-monospace" readonly x-ref="field"
                       value="<?= esc($feed['url'], 'attr'); ?>" aria-label="<?= esc(lang('Feeds.admin.url'), 'attr'); ?>">
                <button type="button" class="btn" x-on:click="copy">
                    <?= icon('copy'); ?><span x-text="label" aria-live="polite"><?= lang('Feeds.admin.copy'); ?></span>
                </button>
            </div>
        <?php else : ?>
            <span class="text-secondary small"><?= esc(lang('Feeds.admin.disabledUrl')); ?></span>
        <?php endif; ?>
    </td>
    <td class="text-nowrap">
        <?= $run === null ? '<span class="text-secondary">' . lang('Feeds.admin.never') . '</span>' : esc($run->generatedAt()->toLocalizedString(lang('App.formats.dateTime'))); ?>
    </td>
    <td class="text-end"><?= $run === null ? '–' : esc((string) $run->items); ?></td>
    <td class="text-end">
        <?php if ($run !== null && $run->skippedCount() > 0) : ?>
            <span class="text-warning"><?= esc((string) $run->skippedCount()); ?></span>
        <?php else : ?>
            <?= $run === null ? '–' : '0'; ?>
        <?php endif; ?>
    </td>
    <td>
        <?php if ($feed['enabled']) : ?>
            <form method="post" action="<?= url_to('admin-feed-regenerate', $feed['id']); ?>"
                  hx-post="<?= url_to('admin-feed-regenerate', $feed['id']); ?>"
                  hx-target="#feed-<?= esc($feed['id'], 'attr'); ?>" hx-swap="outerHTML" hx-disabled-elt="find button">
                <?= csrf_field(); ?>
                <button type="submit" class="btn btn-sm"><?= icon('refresh'); ?><?= lang('Feeds.admin.regenerate'); ?></button>
            </form>
        <?php endif; ?>
    </td>
</tr>
<?php if ($run !== null && $run->skipped !== []) : ?>
    <tr>
        <td colspan="6" class="border-top-0 pt-0">
            <div class="alert alert-warning mb-0 py-2" role="status">
                <div class="fw-medium"><?= icon('alert-triangle'); ?><?= lang('Feeds.admin.warnings'); ?></div>
                <ul class="mb-0">
                    <?php foreach ($run->skipped as $reason => $entry) : ?>
                        <li>
                            <?= esc(lang('Feeds.admin.reasons.' . $reason, [$entry['count']])); ?>
                            <?php if ($entry['examples'] !== []) : ?>
                                <span class="text-secondary small">
                                    <?= esc(lang('Feeds.admin.examples', [implode(', ', $entry['examples'])])); ?>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </td>
    </tr>
<?php endif; ?>
</tbody>
