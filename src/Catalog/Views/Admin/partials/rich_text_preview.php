<?php

/**
 * The rendered preview of a formatted description (RichTextController).
 *
 * @var string $html safe HTML from service('richText')
 */
?>
<?php if ($html === ''): ?>
    <p class="text-secondary mb-0"><?= lang('Catalog.admin.richText.previewEmpty'); ?></p>
<?php else: ?>
    <div class="rich-text-preview"><?= $html; ?></div>
<?php endif; ?>
