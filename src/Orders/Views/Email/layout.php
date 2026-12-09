<?php

/**
 * Layout of the order e-mails: the shared frame (IgniterShop\Mail) with a
 * button to the order page and the seller's details in the footer. The header
 * is the shop's name (the frame's default), not the seller's legal name.
 *
 * @var string                $subject
 * @var string                $link    signed URL of the order page
 * @var string                $locale
 * @var array<string, string> $seller  the shop's details (Seller settings)
 */
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject'    => $subject,
    'locale'     => $locale,
    'brand'      => null,
    'content'    => $this->renderSection('content'),
    'action'     => ['url' => $link, 'label' => lang('Orders.mail.viewOrder')],
    'footer'     => lang('Orders.mail.footer', [(string) setting('Shop.name')]),
    'footerHtml' => $seller === [] ? '' : view('IgniterShop\Mail\Views\Email\_seller', ['seller' => $seller]),
    'width'      => null,
    'customer'   => true,
], ['saveData' => false]); ?>
