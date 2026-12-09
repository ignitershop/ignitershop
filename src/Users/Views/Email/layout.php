<?php

/**
 * Layout of the account e-mails (sign-in codes, magic links, staff
 * invites): the shared frame (IgniterShop\Mail), narrower, with who triggered
 * the e-mail under the content. A view that goes to a customer says so with a
 * `customer` section containing 1 (it then gets the optional signature and
 * links); staff e-mails leave it out, and an e-mail to a staff account (the
 * `user` it is about) never gets them, whatever the view says.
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
    // A view says it is for a customer, but whatever it says, nothing goes to a staff account
    'customer' => trim($this->renderSection('customer')) === '1' && ! (isset($user) && $user instanceof CodeIgniter\Shield\Entities\User && IgniterShop\Users\Services\StaffService::isStaff($user)),
], ['saveData' => false]); ?>
