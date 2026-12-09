<?php

/**
 * The order's timeline with the form for an internal note. Swapped as a
 * whole (outerHTML) after a note is added or deleted. Staff only: notes
 * never reach the customer.
 *
 * @var \IgniterShop\Orders\Entities\Order               $order
 * @var list<\IgniterShop\Orders\Data\TimelineEntry>     $timeline
 * @var array<string, string>                        $noteErrors
 * @var string|null                                  $noteBody   the text sent back after an error
 */
$noteBody ??= '';
$noteError = $noteErrors['body'] ?? null;
?>
<div class="card mt-3" id="order-timeline">
    <div class="card-header"><h3 class="card-title"><?= lang('Orders.timeline.title'); ?></h3></div>
    <div class="card-body border-bottom">
        <form method="post" action="<?= url_to('admin-order-note-create', $order->id); ?>"
              hx-post="<?= url_to('admin-order-note-create', $order->id); ?>" hx-target="#order-timeline" hx-swap="outerHTML">
            <?= csrf_field(); ?>
            <label class="form-label" for="order-note-body"><?= lang('Orders.notes.body'); ?></label>
            <textarea id="order-note-body" name="body"<?= field_aria('order-note-body', true, $noteError !== null); ?> rows="2" maxlength="<?= config(\IgniterShop\Orders\Config\Orders::class)->noteMaxLength; ?>" required
                      class="form-control<?= $noteError === null ? '' : ' is-invalid'; ?>"
                      placeholder="<?= esc(lang('Orders.notes.placeholder'), 'attr'); ?>"><?= esc($noteBody); ?></textarea>
            <?php if ($noteError !== null): ?><div class="invalid-feedback" id="order-note-body-error"><?= esc($noteError); ?></div><?php endif; ?>
            <div class="d-flex align-items-center gap-2 mt-2">
                <button type="submit" class="btn"><?= icon('message-plus'); ?><?= lang('Orders.notes.add'); ?></button>
                <span class="form-hint m-0" id="order-note-body-hint"><?= lang('Orders.notes.internal'); ?></span>
            </div>
        </form>
    </div>
    <div class="card-body">
        <?php if ($timeline === []): ?>
            <p class="text-secondary mb-0"><?= lang('Orders.timeline.empty'); ?></p>
        <?php else: ?>
            <ul class="timeline" data-timeline>
                <?php foreach ($timeline as $entry): ?>
                    <li class="timeline-event" data-timeline-type="<?= esc($entry->type, 'attr'); ?>">
                        <div class="timeline-event-icon"><?= icon($entry->icon()); ?></div>
                        <div class="card timeline-event-card">
                            <div class="card-body">
                                <div class="d-flex flex-wrap align-items-start gap-2">
                                    <div class="flex-fill">
                                        <h4 class="mb-1"><?= esc($entry->title); ?></h4>
                                        <div class="text-secondary small">
                                            <time datetime="<?= esc($entry->at->format('c'), 'attr'); ?>"><?= esc($entry->at->toLocalizedString(lang('App.formats.dateTime'))); ?></time>
                                            · <?= esc($entry->author); ?>
                                        </div>
                                    </div>
                                    <?php if ($entry->deletable && $entry->noteId !== null): ?>
                                        <form method="post" action="<?= url_to('admin-order-note-delete', $order->id, $entry->noteId); ?>"
                                              hx-post="<?= url_to('admin-order-note-delete', $order->id, $entry->noteId); ?>" hx-target="#order-timeline" hx-swap="outerHTML"
                                              hx-confirm="<?= esc(lang('Orders.notes.confirmDelete'), 'attr'); ?>">
                                            <?= csrf_field(); ?>
                                            <button type="submit" class="btn btn-sm btn-ghost-danger" aria-label="<?= esc(lang('Orders.notes.delete'), 'attr'); ?>"><?= icon('trash'); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <?php if ($entry->detail !== null && $entry->detail !== ''): ?>
                                    <p class="mb-0 mt-2 text-break"><?= nl2br(esc($entry->detail)); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
