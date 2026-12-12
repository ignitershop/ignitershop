<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Orders\Services\OrderSettings;

/**
 * Orders, see docs/order-management.md. These are defaults (overridable in
 * .env with the `orders.` prefix); Orders › Settings stores the unpaid
 * order lifetime, the order link lifetime, the dispatch time and the
 * made-to-order text with codeigniter4/settings, and current() puts them
 * on top.
 */
class Orders extends BaseConfig
{
    /**
     * Queue the order e-mails are pushed to. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * Status changes the customer gets an e-mail about: those with a
     * template (`shipped`, `cancelled`, `processing`). Add `processing` to
     * tell the customer that work on the order has started; it is off by
     * default.
     *
     * @var list<string>
     */
    public array $statusMails = ['shipped', 'cancelled'];

    /**
     * Order e-mails show a small picture in each item row (the variant's or
     * the product's first image).
     */
    public bool $mailItemImages = false;

    /**
     * Width in pixels of those pictures.
     */
    public int $mailItemImageWidth = 64;

    /**
     * Order e-mails show the steps of the order (received, paid, being
     * prepared, shipped) with the current one highlighted.
     */
    public bool $mailProgress = false;

    /**
     * Days a signed link to an order (order page, invoices, pay button,
     * withdrawal and complaint forms) stays valid, counted from when it was
     * made (an e-mail: when it was sent). Null or 0: links never expire.
     * An expired link offers a new one by e-mail. Editable in Orders ›
     * Settings.
     */
    public ?int $linkLifetimeDays = 90;

    /**
     * New links an expired one can request: one per order every
     * linkResendCooldown seconds, at most linkResendDailyLimit per order a
     * day, and linkResendsPerHour requests per client an hour.
     */
    public int $linkResendCooldown = 300;

    public int $linkResendDailyLimit = 5;
    public int $linkResendsPerHour   = 10;

    /**
     * Orders per page in the admin list.
     */
    public int $perPage = 25;

    /**
     * Low-stock alert: the seller gets one e-mail when an order takes a
     * tracked variant from above this many pieces to this many or fewer.
     * Orders that sell it while it is already low send nothing more.
     */
    public int $lowStockThreshold = 2;

    /**
     * Online payments: requests per minute and IP to start a payment or
     * to come back from the gateway.
     */
    public int $paymentAttemptsPerMinute = 10;

    /**
     * Seconds after starting a payment during which the same browser,
     * coming back from the gateway, is taken to its order page.
     */
    public int $paymentReturnLifetime = 7200;

    /**
     * Gateway notifications: requests per minute and IP, and the largest
     * body accepted.
     */
    public int $notificationsPerMinute = 120;

    public int $notificationMaxBytes = 65536;

    /**
     * Longest internal note on an order, in characters.
     */
    public int $noteMaxLength = 2000;

    /**
     * Most orders one bulk action of the admin list (status change,
     * packing slips, pick list) takes at once.
     */
    public int $bulkLimit = 100;

    /**
     * Days after placing an order still pending and unpaid with a method
     * that requires prepayment (PaymentDriverInterface::requiresPrepayment())
     * is cancelled by `orders:release-unpaid`, which puts its stock back.
     * Null or 0 turns it off. Editable in Orders › Settings.
     */
    public ?int $unpaidOrderLifetime = 14;

    /**
     * Working days (WorkingDayCalendarInterface) within which the shop
     * dispatches an order, counted from the next working day after it was
     * placed (after the payment arrived, for a method paid in advance), with
     * no cutoff time. The order page shows the expected dispatch date while
     * the order is not shipped. Opt-in: null or 0 (the default) shows no date. Editable in Orders › Settings.
     */
    public ?int $shipWithinWorkingDays = null;

    /**
     * A line for made-to-order goods on the order page, below the dispatch
     * date (for example how much longer such an order takes). Empty: none.
     * Plain text; editable in Orders › Settings.
     */
    public string $madeToOrderNote = '';

    /**
     * The defaults above with what the admin set (Services\OrderSettings)
     * on top. A stored null is the admin turning a limit off.
     */
    public static function current(): self
    {
        $config = clone config(self::class);

        foreach (array_keys(OrderSettings::FIELDS) as $field) {
            $value            = setting('Orders.' . $field);
            $config->{$field} = $value === null || $value === '' ? null : (int) $value;
        }

        $note = setting('Orders.madeToOrderNote');

        if ($note !== null) {
            $config->madeToOrderNote = is_scalar($note) ? trim((string) $note) : '';
        }

        return $config;
    }
}
