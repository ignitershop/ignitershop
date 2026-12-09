<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Services;

use CodeIgniter\Settings\Settings;

/**
 * Whether the seller is a VAT payer: the one place that decides it.
 *
 * The switch is the seller's VAT ID (setting('Seller.vatId')): set means a
 * VAT payer, empty or missing means not. A VAT payer shows VAT on the cart,
 * orders, e-mails and invoices; a non-payer shows final prices only, with
 * the note that the seller is not a VAT payer.
 *
 * The answer is read once per instance (one request); codeigniter4/settings
 * keeps the stored values in memory as well. Orders and invoices store the
 * mode they were made in, so a later change never alters them.
 */
class VatMode
{
    /**
     * @param bool|null $vatPayer a fixed answer (tests, snapshots); null reads the settings
     */
    public function __construct(private ?bool $vatPayer = null, private readonly ?Settings $settings = null)
    {
    }

    public function isVatPayer(): bool
    {
        if ($this->vatPayer === null) {
            $settings       = $this->settings ?? service('settings');
            $this->vatPayer = self::isVatId($settings->get('Seller.vatId'));
        }

        return $this->vatPayer;
    }

    /**
     * Whether a VAT ID value makes its holder a VAT payer.
     */
    public static function isVatId(mixed $vatId): bool
    {
        return is_scalar($vatId) && trim((string) $vatId) !== '';
    }
}
