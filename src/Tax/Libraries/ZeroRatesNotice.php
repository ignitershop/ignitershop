<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Libraries;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface;
use IgniterShop\Admin\Data\DashboardNotice;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Tax\Services\TaxClassAdmin;

/**
 * Tells a shop that sells as a VAT payer while every tax class is at 0 %
 * to set its rates: the state a shop without a country pack starts in,
 * where orders and invoices would show no tax. For staff who may change
 * the settings.
 */
class ZeroRatesNotice implements DashboardNoticeProviderInterface
{
    public function __construct(private readonly VatMode $vatMode = new VatMode(), private readonly ?TaxClassAdmin $classes = null)
    {
    }

    public function notices(User $user): array
    {
        if (! $user->can('admin.settings') || ! $this->vatMode->isVatPayer()) {
            return [];
        }

        if (! ($this->classes ?? new TaxClassAdmin())->everyRateIsZero()) {
            return [];
        }

        return [
            new DashboardNotice(
                lang('Tax.notice.title'),
                lang('Tax.notice.text'),
                url_to('admin-tax-classes'),
                lang('Tax.notice.action'),
                DashboardNotice::WARNING,
                'receipt-tax',
            ),
        ];
    }
}
