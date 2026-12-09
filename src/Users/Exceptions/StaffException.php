<?php

declare(strict_types=1);

namespace IgniterShop\Users\Exceptions;

use RuntimeException;

/**
 * A staff change that is not allowed. The message is translated, ready to
 * show in the admin.
 */
class StaffException extends RuntimeException
{
    public static function forSelf(): self
    {
        return new self(lang('Users.staff.errors.self'));
    }

    public static function forLastSuperadmin(): self
    {
        return new self(lang('Users.staff.errors.lastSuperadmin'));
    }

    public static function forEmailTaken(): self
    {
        return new self(lang('Users.staff.errors.emailTaken'));
    }

    public static function forGroup(): self
    {
        return new self(lang('Users.staff.errors.group'));
    }

    public static function forNotStaff(): self
    {
        return new self(lang('Users.staff.errors.notStaff'));
    }
}
