<?php

/**
 * The answer to an admin htmx request that changes something in place
 * (drag and drop, a switch in a list) and so swaps nothing itself: a toast
 * added to the corner (#admin-toasts, a live region) and the new CSRF token
 * for every form on the page, both out of band. Each verified POST regenerates the token
 * (Security::$regenerate), so without it the next form on the page would
 * fail.
 *
 * @var 'danger'|'info'|'success' $type
 * @var string                    $message
 */
$icon = ['success' => 'circle-check', 'info' => 'info-circle', 'danger' => 'alert-circle'][$type] ?? 'circle-check';
?>
<div hx-swap-oob="beforeend:#admin-toasts">
    <div class="toast show border-<?= $type; ?>" <?= $type === 'danger' ? 'role="alert"' : 'data-autohide="6000"'; ?> aria-atomic="true">
        <div class="toast-body d-flex align-items-start gap-2">
            <span class="toast-status text-<?= $type; ?>"><?= icon($icon); ?></span>
            <div class="flex-fill"><?= esc($message); ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="<?= esc(lang('App.admin.close'), 'attr'); ?>"></button>
        </div>
    </div>
</div>
<input type="hidden" name="<?= esc(csrf_token(), 'attr'); ?>" value="<?= esc(csrf_hash(), 'attr'); ?>" hx-swap-oob="outerHTML:input[name='<?= esc(csrf_token(), 'attr'); ?>']">
