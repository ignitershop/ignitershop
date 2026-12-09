<?php

/**
 * Layout of the e-mails to the seller (new order, low stock): the shared
 * frame (IgniterShop\Mail) with a link to the admin.
 *
 * @var string $subject
 * @var string $link    admin URL of the order
 * @var string $locale
 */
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject' => $subject,
    'locale'  => $locale,
    'content' => $this->renderSection('content'),
    'action'  => ['url' => $link, 'label' => lang('Orders.sellerMail.open'), 'style' => 'link'],
    'brand' => null,
    'footer' => null,
    'footerHtml' => null,
    'width' => null,
    'customer' => false,
], ['saveData' => false]); ?>
