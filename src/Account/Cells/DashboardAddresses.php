<?php

declare(strict_types=1);

namespace IgniterShop\Account\Cells;

use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Models\CustomerAddressModel;

/**
 * The default shipping and billing address on the account dashboard (slot
 * `account.dashboard`, registered in Config\Registrar), with a link to the
 * addresses page. Nothing for a customer without a default address.
 *
 * @internal
 */
final class DashboardAddresses
{
    /**
     * @param array{customerId: int, userId: int} $params
     */
    public function dashboard(array $params): string
    {
        $customerId = $params['customerId'];
        $model      = model(CustomerAddressModel::class, false);
        $addresses  = [];

        foreach ([CustomerAddress::TYPE_SHIPPING, CustomerAddress::TYPE_BILLING] as $type) {
            $address = $model->findDefault($customerId, $type);

            if ($address !== null) {
                $addresses[$type] = $address;
            }
        }

        if ($addresses === []) {
            return '';
        }

        return view('IgniterShop\Account\Views\Shop\_dashboard_addresses', ['addresses' => $addresses], ['saveData' => false]);
    }
}
