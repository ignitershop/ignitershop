<?php

declare(strict_types=1);

namespace IgniterShop\Account\Cells;

/**
 * The GDPR buttons in the header of the admin customer detail (slot
 * `customers.admin.actions`, shown while the customer is not anonymised):
 * the data export, and the erasure for staff with customers.anonymise.
 *
 * @internal
 */
final class AdminCustomerActions
{
    public function admin(int $customerId, ?int $userId): string
    {
        $html = '<a href="' . url_to('admin-customer-export', $customerId) . '" class="btn">' . lang('Customers.admin.export') . '</a>';

        if (auth()->user()?->can('customers.anonymise') === true) {
            $html .= "\n" . '<a href="' . url_to('admin-customer-anonymise-confirm', $customerId) . '" class="btn btn-outline-danger">' . lang('Customers.admin.anonymise.button') . '</a>';
        }

        return $html;
    }
}
