<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;

/**
 * @internal
 */
final class FakeUserTest extends DatabaseTestCase
{
    public function testFakeUsersNeverShareAUsername(): void
    {
        // fake() builds a new Faker for every call, so Faker's unique() does
        // not see the earlier users: the same random state gives the same name.
        mt_srand(42);

        /** @var User $first */
        $first = fake(UserModel::class);
        mt_srand(42);

        /** @var User $second */
        $second = fake(UserModel::class);
        mt_srand();

        $this->assertNotSame($first->username, $second->username);
    }
}
