<?php

/**
 * Flash messages of the last redirect as toasts in a corner. The container
 * is the polite live region, so a success or an info needs no role of its
 * own; it hides itself after a while (admin.js; it waits while the pointer or
 * the focus is on it). An error is an alert and stays until closed. Without
 * JavaScript they are plain markup and stay visible. The template is the
 * toast admin-feedback.js adds when an htmx request fails.
 *
 * @var array{success: array<array-key, string>, info: array<array-key, string>, danger: array<array-key, string>} $adminToasts
 */
$icons = ['success' => 'circle-check', 'info' => 'info-circle', 'danger' => 'alert-circle'];
?>
<div class="toast-container admin-toasts position-fixed end-0 p-3" id="admin-toasts" aria-live="polite">
    <?php foreach ($adminToasts as $type => $messages): ?>
        <?php foreach ($messages as $message): ?>
            <div class="toast show border-<?= $type; ?>" <?= $type === 'danger' ? 'role="alert"' : 'data-autohide="6000"'; ?> aria-atomic="true">
                <div class="toast-body d-flex align-items-start gap-2">
                    <span class="toast-status text-<?= $type; ?>"><?= icon($icons[$type] ?? 'circle-check'); ?></span>
                    <div class="flex-fill"><?= esc($message); ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="<?= esc(lang('App.admin.close'), 'attr'); ?>"></button>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>
</div>
<template id="admin-toast-request-failed">
    <div class="toast show border-danger" role="alert" aria-atomic="true">
        <div class="toast-body d-flex align-items-start gap-2">
            <span class="toast-status text-danger"><?= icon('alert-circle'); ?></span>
            <div class="flex-fill"><?= esc(lang('App.admin.requestFailed')); ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="<?= esc(lang('App.admin.close'), 'attr'); ?>"></button>
        </div>
    </div>
</template>
