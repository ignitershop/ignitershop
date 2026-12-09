<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Cart\Services\CartReminderSettings;

/**
 * Abandoned cart reminder e-mails, sent by `php spark cart:remind` (every
 * 15 minutes from app/Config/Tasks.php). See docs/cart-reminders.md.
 *
 * Override in .env with the `cartreminders.` prefix (the class name in lower case), e.g.
 * `cartreminders.enabled = true`.
 */
class CartReminders extends BaseConfig
{
    /**
     * Nothing is stored for reminders or sent while this is false.
     */
    public bool $enabled = false;

    /**
     * Only carts whose owner gave marketing consent (ticked at checkout,
     * or on their customer record) get a reminder. Turning this off sends
     * on legitimate interest instead; see the legal note in the docs.
     */
    public bool $requireMarketingConsent = true;

    /**
     * Hours since the cart's last change before a reminder goes.
     */
    public int $delayHours = 3;

    /**
     * Carts untouched for longer than this many hours are left alone.
     */
    public int $maxAgeHours = 72;

    /**
     * Hours after the first reminder when a second one goes, if the cart
     * is still open and unchanged. 0 sends only one reminder.
     */
    public int $secondReminderAfterHours = 0;

    /**
     * Hours the "complete your order" link in the e-mail stays valid.
     */
    public int $linkLifetimeHours = 168;

    /**
     * Carts handled per run of cart:remind.
     */
    public int $batchSize = 200;

    /**
     * Days counted by the dashboard card.
     */
    public int $statsDays = 30;

    /**
     * Queue of the e-mails. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * Width in pixels of the product images in the e-mail.
     */
    public int $imageWidth = 80;

    /**
     * The defaults above with what the admin set in Marketing › Cart
     * reminders (codeigniter4/settings, Services\CartReminderSettings) on
     * top. Everything that sends or offers reminders reads this.
     */
    public static function current(): self
    {
        $config = clone config(self::class);

        foreach (CartReminderSettings::FIELDS as $field) {
            $value = setting('CartReminders.' . $field);

            if ($value === null || $value === '') {
                continue;
            }

            $config->{$field} = is_bool($config->{$field}) ? in_array($value, [true, 1, '1', 'true'], true) : (int) $value;
        }

        return $config;
    }
}
