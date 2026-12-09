<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Reviews\Services\ReviewSettings;

/**
 * Product reviews, see docs/reviews.md. These are defaults (overridable in
 * .env with the `reviews.` prefix); Marketing › Reviews › Settings stores
 * the switches and timing with codeigniter4/settings, and current() puts
 * them on top.
 */
class Reviews extends BaseConfig
{
    /**
     * Whether `reviews:request` e-mails customers a link to review what
     * they bought. Off until the shop decides to ask.
     */
    public bool $requestsEnabled = false;

    /**
     * Ask only customers with marketing consent (customers.marketing_consent_at).
     * A review request is an e-mail the customer did not ask for, so the
     * conservative default is consent only, as for cart reminders.
     */
    public bool $requireMarketingConsent = true;

    /**
     * Days after the order was completed (or, when it never was, shipped)
     * before the customer is asked for a review.
     */
    public int $requestDelayDays = 7;

    /**
     * Orders delivered longer ago than this are never asked, so switching
     * the requests on does not e-mail the whole order history.
     */
    public int $requestMaxAgeDays = 60;

    /**
     * Most review requests queued per run of `reviews:request`.
     */
    public int $requestBatch = 200;

    /**
     * Days the signed review link in the e-mail stays valid.
     */
    public int $linkLifetimeDays = 60;

    /**
     * Publish a review at once instead of waiting for the staff. Off: every
     * review is approved or rejected in the admin.
     */
    public bool $autoApprove = false;

    /**
     * Review POSTs per minute and IP address.
     */
    public int $attemptsPerMinute = 10;

    /**
     * Limits of the review form.
     */
    public int $nameMaxLength = 60;

    public int $titleMaxLength = 120;
    public int $bodyMinLength  = 10;
    public int $bodyMaxLength  = 5000;
    public int $replyMaxLength = 5000;

    /**
     * Photos a customer may add to a review (JPEG, PNG or WebP, limits in
     * Config\ReviewPhotos). 0 switches photos off.
     */
    public int $maxPhotos = 3;

    /**
     * Reviews per page on the product page ("load more") and in the admin.
     */
    public int $perPage = 5;

    public int $adminPerPage = 25;

    /**
     * Queue of the e-mails. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * The defaults above with what the admin set (Services\ReviewSettings).
     */
    public static function current(): self
    {
        $config = clone config(self::class);

        foreach (ReviewSettings::FIELDS as $field) {
            $value = setting('Reviews.' . $field);

            if ($value === null || $value === '') {
                continue;
            }

            $config->{$field} = is_bool($config->{$field}) ? in_array($value, [true, 1, '1', 'true'], true) : (int) $value;
        }

        return $config;
    }
}
