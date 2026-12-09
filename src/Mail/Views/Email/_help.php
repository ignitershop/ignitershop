<?php

/**
 * The help line and the social link under the card of a customer e-mail.
 *
 * @var string                                 $help   may be empty
 * @var array{label: string, url: string}|null $social
 */
?>
<p style="margin: 16px 0 0; text-align: center; font-size: 13px; line-height: 20px;" data-mail-help>
    <?= esc($help); ?>
    <?php if ($social !== null) : ?><a href="<?= esc($social['url'], 'attr'); ?>" style="color: inherit; font-weight: bold;"><?= esc($social['label']); ?></a><?php endif; ?>
</p>
