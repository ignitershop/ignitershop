<?php

/**
 * Out-of-band refresh of every CSRF field on the page. Each verified POST
 * regenerates the token (Security::$regenerate), so after an htmx POST that
 * does not re-render the checkout form, the form's own token is stale; this
 * swaps the new one in.
 */
?>
<input type="hidden" name="<?= esc(csrf_token(), 'attr'); ?>" value="<?= esc(csrf_hash(), 'attr'); ?>" hx-swap-oob="outerHTML:input[name='<?= esc(csrf_token(), 'attr'); ?>']">
