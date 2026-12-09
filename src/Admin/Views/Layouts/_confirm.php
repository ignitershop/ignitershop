<?php

/**
 * The confirmation dialog of the admin. admin.js opens it for every
 * hx-confirm (also on boosted forms) and for window.adminConfirm(), instead
 * of the browser's own confirm box. It looks like a danger dialog unless the
 * element asking says otherwise: data-confirm-tone="primary" for an action
 * that destroys nothing, data-confirm-label for the accept button.
 */
?>
<div class="modal modal-blur fade" id="admin-confirm" tabindex="-1" role="dialog" aria-labelledby="admin-confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-status bg-danger" data-confirm-status></div>
            <div class="modal-body text-center py-4">
                <span class="text-danger mb-2 d-inline-block admin-confirm-icon" data-confirm-icon="danger"><?= icon('alert-triangle'); ?></span>
                <span class="text-primary mb-2 d-none admin-confirm-icon" data-confirm-icon="primary"><?= icon('help-circle'); ?></span>
                <h3 id="admin-confirm-title"><?= lang('App.admin.confirmTitle'); ?></h3>
                <div class="text-secondary" data-confirm-message></div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row g-2">
                        <div class="col"><button type="button" class="btn w-100" data-bs-dismiss="modal"><?= lang('App.admin.cancel'); ?></button></div>
                        <div class="col"><button type="button" class="btn btn-danger w-100" data-confirm-accept data-default-label="<?= esc(lang('App.admin.confirm'), 'attr'); ?>"><?= lang('App.admin.confirm'); ?></button></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
