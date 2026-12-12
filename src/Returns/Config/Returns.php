<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Withdrawal from the contract and complaints.
 */
class Returns extends BaseConfig
{
    /**
     * What complaint numbers start with, before the year and the counter:
     * C2026000001. Set it before the first complaint; numbers already
     * given out keep theirs.
     */
    public string $complaintNumberPrefix = 'C';

    /**
     * Days the consumer has to withdraw, counted from delivery: 14 in the
     * EU, a shop may give more. A deadline on a day of rest moves to the
     * next working day of the shop's calendar
     * (IgniterShop\Core\Config\Calendar).
     */
    public int $withdrawalDays = 14;

    /**
     * Days the consumer has to send the goods back after withdrawing, as
     * the confirmation says (14 in the EU).
     */
    public int $goodsReturnDays = 14;

    /**
     * Days the seller has to refund the payment after receiving the
     * withdrawal, as the confirmation says (14 in the EU).
     */
    public int $refundDays = 14;

    /**
     * Calendar days added to the shipped date when the order was never
     * marked completed, to cover the transit: the period runs from
     * delivery, and starting it later than the law requires is always safe.
     */
    public int $deliveryBufferDays = 5;

    /**
     * Days the seller has to handle a complaint, from its submission.
     * EU law asks for a reasonable time; national law may set the number.
     */
    public int $complaintDays = 30;

    /**
     * Whether a withdrawal from the whole order also refunds the delivery
     * cost the order paid, as EU consumer law requires; a partial
     * withdrawal never does. See WithdrawalRefund.
     */
    public bool $refundShippingOnFullWithdrawal = true;

    /**
     * Payment methods refunded to the card they were paid with, so the
     * withdrawal form does not ask for a bank account.
     *
     * @var list<string>
     */
    public array $cardPaymentMethods = [];

    /**
     * Seconds a visitor who proved access to an order (signed link, or
     * order number and e-mail) may use the withdrawal and complaint forms.
     */
    public int $accessLifetime = 7200;

    /**
     * POSTs per minute and IP address on the public forms.
     */
    public int $attemptsPerMinute = 10;

    /**
     * Queue of the e-mails. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * Records per page in the admin lists.
     */
    public int $perPage = 25;

    /**
     * Complaint photos: stored outside the web root, re-encoded as JPEG.
     */
    public string $photoPath = WRITEPATH . 'complaints/';

    /**
     * Most photos on one complaint. The form takes several at once; the
     * checks below apply to each file.
     */
    public int $photoMaxCount = 5;

    /**
     * Largest accepted photo, in bytes.
     */
    public int $photoMaxBytes = 10 * 1024 * 1024;

    /**
     * Largest accepted side and most pixels, so decoding fits in memory.
     * The form is public: GD needs 4-5 bytes a pixel, so 24 MP decodes to
     * about 100-120 MB. The photo is scaled down to photoStoredSide before
     * any other step, so no second full-size copy is made.
     */
    public int $photoMaxSide = 8000;

    public int $photoMaxPixels = 24_000_000;

    /**
     * Longest side of the stored photo; larger photos are scaled down.
     */
    public int $photoStoredSide = 2000;

    public int $photoQuality = 85;
}
