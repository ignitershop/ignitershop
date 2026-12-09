<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;

/**
 * @internal
 */
final class DashboardAccessTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        // actingAs() keeps the user in the shared auth service between tests
        auth()->logout();
    }

    protected function tearDown(): void
    {
        // Don't leave a signed-in user behind for the next test class
        auth()->logout();

        parent::tearDown();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testAdminSeesDashboard(): void
    {
        $result = $this->actingAs($this->userInGroup('admin'))->get('admin');

        $result->assertOK();
        $result->assertSee(lang('Admin.dashboard.title'));
    }

    private function userInGroup(string $group): User
    {
        /** @var User $user */
        $user = fake(UserModel::class);
        $user->addGroup($group);

        return $user;
    }
}
