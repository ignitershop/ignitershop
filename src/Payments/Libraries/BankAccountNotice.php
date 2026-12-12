<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface;
use IgniterShop\Admin\Data\DashboardNotice;
use IgniterShop\Payments\Contracts\ConfigurablePaymentDriverInterface;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Exceptions\InvalidDriverException;
use IgniterShop\Payments\Models\PaymentMethodModel;

/**
 * Tells staff that an active bank transfer method has no account (no IBAN
 * in the settings or in `payments.bankIban`), so it is not offered at the
 * cart and the checkout. For staff who may change the settings.
 *
 * @internal
 */
final readonly class BankAccountNotice implements DashboardNoticeProviderInterface
{
    private PaymentMethodModel $methods;
    private PaymentDriverFactory $drivers;

    public function __construct(?PaymentMethodModel $methods = null, ?PaymentDriverFactory $drivers = null)
    {
        $this->methods = $methods ?? model(PaymentMethodModel::class, false);
        $this->drivers = $drivers ?? new PaymentDriverFactory();
    }

    public function notices(User $user): array
    {
        if (! $user->can('admin.settings') || ! $this->hasUnconfiguredBankTransfer()) {
            return [];
        }

        return [
            new DashboardNotice(
                lang('Payments.notice.title'),
                lang('Payments.notice.text'),
                url_to('admin-settings') . '#field-iban',
                lang('Payments.notice.action'),
                DashboardNotice::WARNING,
                'credit-card',
            ),
        ];
    }

    private function hasUnconfiguredBankTransfer(): bool
    {
        foreach ($this->methods->findActive() as $method) {
            if (! $method instanceof PaymentMethod || $method->driverCode() !== BankTransfer::CODE) {
                continue;
            }

            try {
                $driver = $this->drivers->make(BankTransfer::CODE);
            } catch (InvalidDriverException) {
                return false;
            }

            if ($driver instanceof ConfigurablePaymentDriverInterface && ! $driver->isConfigured()) {
                return true;
            }
        }

        return false;
    }
}
