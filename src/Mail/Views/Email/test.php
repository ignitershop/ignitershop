<?php

/**
 * The test e-mail of Settings › E-mail, in the shared frame.
 *
 * @var string $provider label of the provider in use
 */
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject' => lang('Mail.test.subject'),
    'content' => '<p style="margin: 0 0 12px;">' . esc(lang('Mail.test.body')) . '</p>'
        . '<p style="margin: 0; color: #78716c;">' . esc(lang('Mail.test.via', [$provider])) . '</p>',
    'locale' => null,
    'brand' => null,
    'action' => null,
    'footer' => null,
    'footerHtml' => null,
    'width' => null,
    'customer' => false,
], ['saveData' => false]); ?>
