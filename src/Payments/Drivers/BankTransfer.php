<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Drivers;

use Closure;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Contracts\ConfigurablePaymentDriverInterface;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Libraries\PaymentReference;

/**
 * Offline bank transfer. The customer quotes the order's payment reference
 * (Payments::$reference; the order number by default).
 *
 * The account comes from the shop settings edited in the admin
 * (setting('Seller.iban'), 'Seller.bic', 'Seller.bankBeneficiary'). Without an
 * IBAN there, the whole account comes from this domain's config (.env),
 * so an IBAN is never paired with another account's BIC or holder.
 *
 * With no IBAN in either place the method is not configured: it is not
 * offered at the cart or the checkout, and the dashboard says so.
 */
class BankTransfer implements ConfigurablePaymentDriverInterface
{
    /**
     * Stored in the `driver` column; never change it.
     */
    public const string CODE = 'bank_transfer';

    private readonly Payments $config;

    /**
     * @var Closure(string): mixed
     */
    private readonly Closure $setting;

    /**
     * @param (Closure(string): mixed)|null $setting reads a setting by key; setting() by default
     */
    public function __construct(?Payments $config = null, ?Closure $setting = null)
    {
        $this->config  = $config ?? config(Payments::class);
        $this->setting = $setting ?? static fn (string $key): mixed => setting($key);
    }

    public function label(): string
    {
        return lang('Payments.drivers.bankTransfer');
    }

    public function isConfigured(): bool
    {
        return $this->settingString('Seller.iban') !== '' || trim($this->config->bankIban) !== '';
    }

    public function start(PaymentMethod $method, PaymentContext $context): PaymentInstruction
    {
        $iban = $this->settingString('Seller.iban');

        if ($iban !== '') {
            $bic         = $this->settingString('Seller.bic');
            $beneficiary = $this->settingString('Seller.bankBeneficiary');
            $beneficiary = $beneficiary !== '' ? $beneficiary : $this->settingString('Seller.companyName');
        } else {
            $iban        = $this->config->bankIban;
            $bic         = $this->config->bankBic;
            $beneficiary = '';
        }

        $details = [
            'beneficiary'  => $beneficiary !== '' ? $beneficiary : $this->config->bankBeneficiary,
            'iban'         => $iban,
            'reference'    => PaymentReference::for($context->orderNumber, $this->config),
            'amount_gross' => $context->amountGross,
            'due_days'     => $this->config->bankTransferDueDays,
            'order_number' => $context->orderNumber,
        ];

        if ($bic !== '') {
            $details['bic'] = $bic;
        }

        return PaymentInstruction::offline('Payments.bankTransfer.instructions', $details);
    }

    public function feeGross(PaymentMethod $method): int
    {
        return $method->feeGross();
    }

    public function isOnline(): bool
    {
        return false;
    }

    public function requiresPrepayment(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    private function settingString(string $key): string
    {
        $value = ($this->setting)($key);

        return is_string($value) ? trim($value) : '';
    }
}
