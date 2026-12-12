<?php

declare(strict_types=1);

namespace IgniterShop\Account\Exceptions;

use CodeIgniter\Exceptions\HTTPExceptionInterface;
use RuntimeException;

/**
 * What the signed-in user cannot do in their account: get a customer
 * record (the account is not activated, its e-mail is not a valid customer
 * address, or it belongs to another account's customer), or delete a staff
 * account. Answered with 403.
 */
class AccountException extends RuntimeException implements HTTPExceptionInterface
{
    public static function forNoCustomer(): self
    {
        return new self(lang('Account.errors.noCustomer'), 403);
    }

    /**
     * Staff cannot delete their own account: another administrator deactivates
     * it in the admin, where the last superadmin is protected and audited.
     */
    public static function forStaffDeletion(): self
    {
        return new self(lang('Account.delete.staff'), 403);
    }
}
