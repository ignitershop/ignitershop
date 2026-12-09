<?php

/**
 * The signature at the end of a customer e-mail.
 *
 * @var string $line    a short line, may be empty
 * @var string $name    the signature, in a script font, may be empty
 * @var string $tagline a line under the signature, may be empty
 * @var string $font    font stack of the signature (checked)
 */
?>
<div style="margin: 24px 0 0;" data-mail-signature>
    <?php if ($line !== '') : ?><p style="margin: 0 0 4px;"><?= esc($line); ?></p><?php endif; ?>
    <?php if ($name !== '') : ?><p style="margin: 0; font-family: <?= $font; ?>; font-size: 28px; line-height: 36px;"><?= esc($name); ?></p><?php endif; ?>
    <?php if ($tagline !== '') : ?><p style="margin: 4px 0 0; font-size: 13px; line-height: 20px; opacity: 0.7;"><?= esc($tagline); ?></p><?php endif; ?>
</div>
