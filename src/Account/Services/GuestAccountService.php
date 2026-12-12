<?php

declare(strict_types=1);

namespace IgniterShop\Account\Services;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Services\OrderLinkRequests;
use IgniterShop\Users\Libraries\AuthMailThrottle;
use IgniterShop\Users\Libraries\PasswordlessAccount;
use IgniterShop\Users\Models\UserModel;
use Michalsn\CodeIgniterSignedUrl\Config\Services;
use RuntimeException;
use Throwable;

/**
 * An account for a guest who ordered: from the order page the guest asks for
 * a link, it goes to the order's own e-mail address, and only a click on it
 * (confirmed on a page that explains what an account is) creates the
 * account, activated and without a password. The address is the proof; no
 * account exists before its owner has clicked.
 *
 * - Offered only while no account has that address. An address that has one
 *   (a staff account included) gets "sign in" instead, and nothing is
 *   attached without a sign-in.
 * - The click attaches the order and the earlier guest orders of the same
 *   address, through the address's guest customer (CustomerService::linkUser()).
 * - Asking is throttled per client, per order and per address, and answers
 *   the same whatever the state, so it cannot be used to find out who has an
 *   account.
 *
 * @internal
 */
final readonly class GuestAccountService
{
    public const string OFFER   = 'offer';
    public const string SIGN_IN = 'sign-in';
    public const string NONE    = 'none';

    /**
     * What the order page may offer: OFFER (create an account), SIGN_IN (an
     * account has the address) or NONE (an order already in an account, an
     * address that cannot have one, or accounts that cannot be made).
     */
    public function stateFor(Order $order): string
    {
        $email = $this->emailOf($order);

        if ($order->user_id !== null || $email === '') {
            return self::NONE;
        }

        if ($this->userWith($email) instanceof User) {
            return self::SIGN_IN;
        }

        // The shop does not take new accounts, or such an account could not sign in
        if (! (bool) setting('Auth.allowRegistration') || ! (bool) setting('Auth.allowMagicLinkLogins')) {
            return self::NONE;
        }

        return self::OFFER;
    }

    /**
     * Whether this client may ask now. Counts the request if so.
     */
    public function clientAllowed(string $ipAddress): bool
    {
        return service('throttler')->check('guest-account-client-' . ClientAddress::key($ipAddress), 5, HOUR) !== false;
    }

    /**
     * Mails the confirmation link to the order's address (with who asked, as
     * the other account e-mails do) when an account
     * can be created for it and the limits allow. Returns whether a mail
     * went out, for tests and logs only: the caller answers the same either way.
     */
    public function sendLink(Order $order, string $ipAddress = '', string $userAgent = ''): bool
    {
        if ($this->stateFor($order) !== self::OFFER) {
            return false;
        }

        $email = $this->emailOf($order);

        if (! (new OrderLinkRequests())->orderAllowed($order, 'account') || ! (new AuthMailThrottle())->allowGuestAccount($email)) {
            return false;
        }

        $minutes = (int) ceil((int) setting('Auth.magicLinkLifetime') / 60);
        $mail    = service('email');
        $mail->clear();
        $mail->setTo($email);
        $mail->setSubject(lang('Account.guest.mailSubject'));
        $mail->setMessage(view('IgniterShop\Account\Views\Email\guest_account', [
            'order'     => $order,
            'link'      => $this->confirmUrl($order),
            'minutes'   => $minutes,
            'ipAddress' => $ipAddress,
            'userAgent' => $userAgent,
            'date'      => Time::now()->toDateTimeString(),
        ], ['saveData' => false]));

        if (! $mail->send(false)) {
            log_message('error', 'Guest account link for order {id} was not sent. {debug}', [
                'id'    => $order->id,
                'debug' => $mail->printDebugger(['headers']),
            ]);

            return false;
        }

        return true;
    }

    /**
     * The signed link in the mail; it lives as long as a login link.
     */
    public function confirmUrl(Order $order): string
    {
        return Services::signedurl()
            ->setExpiration(max(60, (int) setting('Auth.magicLinkLifetime')))
            ->urlTo('order-account-confirm', $order->public_id);
    }

    /**
     * The signed action of the "Create an account" form on the order page.
     */
    public function requestUrl(Order $order): string
    {
        return OrderLinks::sign('order-account-request', $order->public_id);
    }

    /**
     * Creates the account for the order's address, if it still has none:
     * activated, in the customer group, with a password nobody knows (the
     * user signs in with a link and may set one later), and links the
     * address's guest customer, which brings this order and the earlier
     * guest orders of the address into it. Everything or nothing.
     *
     * Returns the new user, or null when nothing was created (an account
     * has the address by now, so a second click on the same link does
     * nothing).
     */
    public function createFor(Order $order): ?User
    {
        if ($this->stateFor($order) !== self::OFFER) {
            return null;
        }

        $email = $this->emailOf($order);
        $db    = db_connect(config('Auth')->DBGroup);
        $users = model(UserModel::class, false);

        $db->transException(true)->transBegin();

        try {
            $user = $users->createNewUser(['email' => $email, 'password' => bin2hex(random_bytes(32))]);
            $user->username ??= null;
            $users->save($user);

            $user = $users->findById($users->getInsertID());
            assert($user instanceof User);

            $users->addToDefaultGroup($user);
            $user->activate();
            PasswordlessAccount::mark($user);

            // activate() writes the row only; linkUser() reads the entity
            $user = $users->findById((int) $user->id);
            assert($user instanceof User);

            // The address's guest customer, with this order and the earlier guest orders of the address
            $customer = (new CustomerService())->linkUser($user);

            if (! $customer instanceof Customer || (int) $customer->id !== $order->customer_id) {
                throw new RuntimeException('The order does not belong to the guest customer of its address.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('warning', 'Guest account for order {id} was not created: {message}', ['id' => $order->id, 'message' => $e->getMessage()]);

            return null;
        } finally {
            $db->transException(false);
        }

        return $user;
    }

    private function userWith(string $email): ?User
    {
        $user = model(UserModel::class, false)->findByCredentials(['email' => $email]);

        return $user instanceof User ? $user : null;
    }

    private function emailOf(Order $order): string
    {
        $email = CustomerModel::normaliseEmail($order->email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? '' : $email;
    }
}
