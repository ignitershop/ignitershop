<?php

/**
 * Layout of the account e-mails (sign-in codes, magic links, staff
 * invites): the shared frame (IgniterShop\Mail), narrower, with who triggered
 * the e-mail under the content.
 */
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject' => $this->renderSection('title'),
    'content' => $this->renderSection('content') . $this->include('IgniterShop\Users\Views\Email\_details'),
    'width'   => 480,
    'locale' => null,
    'brand' => null,
    'action' => null,
    'footer' => null,
    'footerHtml' => null,
    'customer' => false,
], ['saveData' => false]); ?>
