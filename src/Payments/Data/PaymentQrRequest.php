<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

/**
 * A bank transfer to be paid, as a payment QR code needs it: who is paid,
 * how much and with which reference. Built from the bank transfer details
 * of an order or from an invoice; a provider turns it into the QR text of
 * its standard.
 */
final readonly class PaymentQrRequest
{
    /**
     * The beneficiary's IBAN in electronic form (no spaces, upper case).
     */
    public string $iban;

    /**
     * The BIC of the beneficiary's bank in electronic form, or ''.
     */
    public string $bic;

    /**
     * ISO 4217 code, upper case.
     */
    public string $currency;

    /**
     * @param int    $amount      amount to pay in minor units (cents)
     * @param string $reference   what the shop matches the payment by (BankTransfer's `reference`)
     * @param string $beneficiary name of the account holder
     * @param string $note        message for the beneficiary, e.g. "Order 2026000123"
     */
    public function __construct(
        string $iban,
        public int $amount,
        string $currency,
        string $bic = '',
        public string $reference = '',
        public string $beneficiary = '',
        public string $note = '',
    ) {
        $this->iban     = self::accountCode($iban);
        $this->bic      = self::accountCode($bic);
        $this->currency = strtoupper(trim($currency));
    }

    /**
     * From the details an offline payment driver keeps on a payment
     * (iban, bic, beneficiary, reference, amount_gross in minor
     * units). Details without an account, or with an amount that is not
     * an integer, give a request that is not payable.
     *
     * @param array<string, int|string> $details
     */
    public static function fromDetails(array $details, string $currency, string $note = ''): self
    {
        $amount = $details['amount_gross'] ?? null;

        return new self(
            iban: (string) ($details['iban'] ?? ''),
            amount: is_int($amount) ? $amount : 0,
            currency: $currency,
            bic: (string) ($details['bic'] ?? ''),
            reference: (string) ($details['reference'] ?? ''),
            beneficiary: (string) ($details['beneficiary'] ?? ''),
            note: $note,
        );
    }

    /**
     * Whether there is something a bank could pay: an account, a positive
     * amount and a currency. Providers add the limits of their standard.
     */
    public function isPayable(): bool
    {
        return $this->iban !== '' && $this->amount > 0 && preg_match('/^[A-Z]{3}$/', $this->currency) === 1;
    }

    /**
     * The country of the account: the first two letters of the IBAN, or
     * '' when it does not start with a country code.
     */
    public function ibanCountry(): string
    {
        return preg_match('/^[A-Z]{2}/', $this->iban, $match) === 1 ? $match[0] : '';
    }

    private static function accountCode(string $value): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $value));
    }
}
