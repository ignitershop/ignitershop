<?php

/**
 * Summary of every error of a form.
 *
 * @var array<string, string> $errors
 */
?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <h4 class="alert-title"><?= lang('Catalog.admin.formHasErrors'); ?></h4>
        <ul class="mb-0">
            <?php foreach ($errors as $message): ?>
                <li><?= esc($message); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
