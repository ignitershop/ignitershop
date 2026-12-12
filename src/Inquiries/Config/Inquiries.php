<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Inquiries\Contracts\InquiryTypeInterface;
use IgniterShop\Inquiries\Services\InquirySettings;

/**
 * Customer requests of the types packages register, and quotes. These are
 * defaults (overridable in .env with the `inquiries.` prefix); Requests ›
 * Settings stores the request budget and photo retention with
 * codeigniter4/settings, and current() puts them on top.
 */
class Inquiries extends BaseConfig
{
    /**
     * The request types, classes implementing
     * IgniterShop\Inquiries\Contracts\InquiryTypeInterface. The platform
     * registers none; an add-on or an installation's package appends its
     * own from its Registrar (`['types' => [MyType::class]]`). Removing a
     * type keeps its stored requests readable (UnknownInquiryType).
     *
     * @var list<class-string<InquiryTypeInterface>>
     */
    public array $types = [];

    /**
     * What inquiry and quote numbers start with, before the year and the
     * counter: Q2026000001. Set it before the first inquiry; numbers
     * already given out keep theirs.
     */
    public string $numberPrefix = 'Q';

    /**
     * Most pieces in one request (a type's rules may allow more).
     */
    public int $maxQuantity = 50;

    /**
     * Photos or sketches per request.
     */
    public int $maxPhotos = 3;

    /**
     * POSTs per minute and IP address on the public forms (request, accept).
     */
    public int $attemptsPerMinute = 5;

    /**
     * Budget of requests; null turns a limit off. Each request keeps its
     * photos and queues e-mails, one to the address the visitor typed.
     * Stored requests are counted in the database. A request that passed
     * the check but was not stored (a photo that could not be decoded, a
     * failed save) also counts, through a best-effort counter in the cache
     * for the same window; a photo refused for its size or type does not.
     *
     * - anonymousPerHour, anonymousPerDay: requests from visitors who are
     *   not signed in, shop-wide, in the last hour and the last 24 hours
     * - perEmailPerDay: requests with the same e-mail address in the last
     *   24 hours, signed in or not
     *
     * A refused visitor sees a neutral message (Inquiries.errors.busy).
     * Editable in Requests › Settings.
     */
    public ?int $anonymousPerHour = 30;

    public ?int $anonymousPerDay = 100;
    public ?int $perEmailPerDay  = 3;

    /**
     * Days after which `inquiries:prune` deletes the photos of a request
     * that was never ordered; null keeps them.
     *
     * - closedPhotoDays: after it was declined or expired (counted from
     *   the status change)
     * - photoRetentionDays: after it was received, whatever its status
     *
     * The request itself stays, without its photos. Editable in Requests ›
     * Settings.
     */
    public ?int $closedPhotoDays = 30;

    public ?int $photoRetentionDays = 180;

    /**
     * Queue of the e-mails. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * Records per page in the admin list.
     */
    public int $perPage = 25;

    /**
     * Quotes: the default and the longest validity in days, and the longest
     * production time in working days.
     */
    public int $defaultValidityDays = 14;

    public int $maxValidityDays   = 90;
    public int $maxProductionDays = 250;

    /**
     * Photos: stored outside the web root, re-encoded as JPEG the same way
     * as complaint photos (IgniterShop\Returns\Libraries\ComplaintPhotos).
     * The form is public: 24 MP decodes to about 100-120 MB in GD (4-5
     * bytes a pixel), scaled down to photoStoredSide before any other step.
     */
    public string $photoPath = WRITEPATH . 'inquiries/';

    public int $photoMaxBytes   = 10 * 1024 * 1024;
    public int $photoMaxSide    = 8000;
    public int $photoMaxPixels  = 24_000_000;
    public int $photoStoredSide = 2000;
    public int $photoQuality    = 85;

    /**
     * The defaults above with what the admin set (Services\InquirySettings)
     * on top. A stored null is the admin turning a limit off.
     */
    public static function current(): self
    {
        $config = clone config(self::class);

        foreach (array_keys(InquirySettings::FIELDS) as $field) {
            $value            = setting('Inquiries.' . $field);
            $config->{$field} = $value === null || $value === '' ? null : (int) $value;
        }

        return $config;
    }
}
