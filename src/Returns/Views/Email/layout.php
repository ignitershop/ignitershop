<?php

/**
 * Layout of the withdrawal and complaint e-mails: the shared frame
 * (IgniterShop\Mail) with a link to the order page or, for the seller, the
 * admin (the `access` mail: its form).
 *
 * @var string $subject
 * @var string $link    the customer's signed order page, or the admin page for the seller
 * @var string $locale
 * @var bool   $seller  whether the mail goes to the seller
 * @var string|null $brand      the header of the seller's e-mails; null: the shop's name
 * @var string|null $actionLabel the link's label instead of "View your order"
 */
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject' => $subject,
    'locale'  => $locale,
    'brand'   => $brand,
    'content' => $this->renderSection('content'),
    'action'  => ['url' => $link, 'label' => $actionLabel ?? lang($seller ? 'Returns.mail.openAdmin' : 'Returns.mail.viewOrder'), 'style' => $actionLabel === null ? 'link' : 'button'],
    'footer'  => $seller ? '' : lang('Returns.mail.footer', [(string) setting('Shop.name')]),
    'footerHtml' => null,
    'width' => null,
    'customer' => ! $seller,
], ['saveData' => false]); ?>
