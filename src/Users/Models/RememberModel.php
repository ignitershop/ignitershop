<?php

declare(strict_types=1);

namespace IgniterShop\Users\Models;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\RememberModel as ShieldRememberModel;
use IgniterShop\Users\Config\AuthGroups;
use Override;
use stdClass;

/**
 * Shield's remember-me tokens, for customers only.
 *
 * A remembered login skips the login actions, so a staff member's token
 * would skip their e-mailed 2FA code. A token that belongs to staff (for
 * example one issued before the user was made an admin) is therefore not
 * found, and is deleted the first time it is presented.
 */
class RememberModel extends ShieldRememberModel
{
    public static function mayRemember(User $user): bool
    {
        return ! $user->inGroup(...AuthGroups::STAFF_GROUPS);
    }

    #[Override]
    public function getRememberToken(string $selector): ?stdClass
    {
        $token = parent::getRememberToken($selector);

        if ($token === null) {
            return null;
        }

        $user = model(UserModel::class)->findById($token->user_id);

        if ($user instanceof User && ! self::mayRemember($user)) {
            $this->purgeRememberTokens($user);

            return null;
        }

        return $token;
    }
}
