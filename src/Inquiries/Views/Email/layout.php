<?php

/**
 * Layout of the request e-mails: the shared frame (IgniterShop\Mail),
 * with a link to the admin for the seller.
 *
 * @var string      $subject
 * @var string|null $link    the signed quote page, the admin page for the seller, or none
 * @var string      $locale
 * @var bool        $seller  whether the mail goes to the seller
 * @var string|null $brand   the header of the seller's e-mails; null: the shop's name
 */
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject' => $subject,
    'locale'  => $locale,
    'brand'   => $brand,
    'content' => $this->renderSection('content'),
    'action'  => $seller && $link !== null ? ['url' => $link, 'label' => lang('Inquiries.mail.openAdmin'), 'style' => 'link'] : null,
    'footer'  => $seller ? '' : lang('Inquiries.mail.footer'),
    'footerHtml' => null,
    'width' => null,
    'customer' => ! $seller,
], ['saveData' => false]); ?>
