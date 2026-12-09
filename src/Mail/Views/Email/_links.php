<?php

/**
 * Links in the footer of a customer e-mail (terms, returns, contact).
 *
 * @var list<array{label: string, url: string}> $links
 */
?>
<p style="margin: 0 0 12px;" data-mail-links>
    <?php foreach ($links as $i => $link) : ?><?= $i > 0 ? ' · ' : ''; ?><a href="<?= esc($link['url'], 'attr'); ?>" style="color: inherit;"><?= esc($link['label']); ?></a><?php endforeach; ?>
</p>
