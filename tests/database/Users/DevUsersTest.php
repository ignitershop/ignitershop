<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use Config\App;
use Config\Database;
use IgniterShop\Account\Exceptions\AccountException;
use IgniterShop\Core\Config\Dev;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\RemoteAddress;
use IgniterShop\Users\Database\Seeds\DevUsersSeeder;
use IgniterShop\Users\Models\UserModel;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Dev users and one-click login stay off anywhere but development on the
 * development host (Dev::$host) for requests from this machine, only the
 * seeded accounts count as dev users, and the seeder never grants groups
 * to an account it did not create.
 *
 * @internal
 */
final class DevUsersTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use FeatureTestTrait;
    use RemoteAddress;

    protected function tearDown(): void
    {
        $this->resetRemoteAddress();
        Factories::reset('config');

        parent::tearDown();
    }

    public function testDevLoginIsOffOutsideDevelopment(): void
    {
        $this->assertFalse(dev_login_enabled());
    }

    #[DataProvider('provideDevLoginNeedsDevelopmentOnTheDevHost')]
    public function testDevLoginNeedsDevelopmentOnTheDevHost(string $environment, string $baseURL, string $host, bool $expected): void
    {
        config(App::class)->baseURL = $baseURL;
        config(Dev::class)->host    = $host;

        $this->assertSame($expected, dev_login_enabled($environment));
    }

    /**
     * @return iterable<string, array{string, string, string, bool}>
     */
    public static function provideDevLoginNeedsDevelopmentOnTheDevHost(): iterable
    {
        yield 'development on the dev host' => ['development', 'https://shop.test/', 'shop.test', true];

        yield 'development on the dev host with a port' => ['development', 'http://shop.test:8080/', 'shop.test', true];

        yield 'production on the dev host' => ['production', 'https://shop.test/', 'shop.test', false];

        yield 'testing on the dev host' => ['testing', 'https://shop.test/', 'shop.test', false];

        yield 'development on the live domain' => ['development', 'https://www.example.com/', 'shop.test', false];

        yield 'a subdomain of the dev host' => ['development', 'https://www.shop.test/', 'shop.test', false];

        yield 'a domain that only starts with the dev host' => ['development', 'https://shop.test.example.com/', 'shop.test', false];

        yield 'a domain that only ends with the dev host' => ['development', 'https://myshop.test/', 'shop.test', false];

        yield 'the dev host in the path only' => ['development', 'https://www.example.com/shop.test/', 'shop.test', false];

        yield 'no dev host configured' => ['development', 'https://shop.test/', '', false];

        yield 'no dev host and no host in the base URL' => ['development', '/', '', false];
    }

    public function testTheRunningEnvironmentDecidesByDefault(): void
    {
        // Even on the dev host: the tests do not run in development
        config(App::class)->baseURL = 'https://shop.test/';
        config(Dev::class)->host    = 'shop.test';

        $this->assertFalse(dev_login_enabled());
    }

    public function testNobodyIsADevUserWithoutADevHost(): void
    {
        $userModel = model(UserModel::class);
        $userModel->save(new User(['username' => 'odd', 'email' => 'odd@example.com', 'password' => 'secret-password-123']));

        config(Dev::class)->host = '';

        $this->assertSame([], $userModel->findDevUsers());
    }

    public function testTheSeederCreatesNobodyOutsideDevelopment(): void
    {
        $this->seed(DevUsersSeeder::class);

        $this->assertSame([], model(UserModel::class)->findDevUsers());
    }

    public function testDevLoginRouteDoesNotExistOutsideDevelopment(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->post('login/dev/1');
    }

    #[DataProvider('provideAWebRequestMustComeFromThisMachineToTheDevHost')]
    public function testAWebRequestMustComeFromThisMachineToTheDevHost(string $hostHeader, string $address, bool $expected): void
    {
        config(App::class)->baseURL = 'http://localhost:8080/';
        config(Dev::class)->host    = 'localhost';
        $this->fromAddress($address);

        $config  = config(App::class);
        $request = new IncomingRequest($config, new SiteURI($config), null, new UserAgent());
        $request->setHeader('Host', $hostHeader);

        $this->assertSame($expected, dev_login_enabled('development', $request));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideAWebRequestMustComeFromThisMachineToTheDevHost(): iterable
    {
        yield 'loopback to the dev host' => ['localhost:8080', '127.0.0.1', true];

        yield 'IPv6 loopback to the dev host' => ['localhost:8080', '::1', true];

        yield 'a remote client' => ['localhost:8080', '203.0.113.7', false];

        yield 'a client on the local network' => ['localhost:8080', '192.168.1.20', false];

        yield 'another host name, e.g. through a proxy' => ['shop.example.com', '127.0.0.1', false];

        yield 'the server address as the host' => ['203.0.113.1:8080', '127.0.0.1', false];

        yield 'no host' => ['', '127.0.0.1', false];
    }

    public function testOnlyTheSeededAccountsAreDevUsers(): void
    {
        $dev = config(Dev::class);

        $this->devUsersSeeder()->run();

        $userModel = model(UserModel::class);
        $userModel->save(new User(['username' => 'technik', 'email' => $dev->email('technik'), 'password' => 'secret-password-123']));
        $userModel->save(new User(['username' => 'lookalike', 'email' => 'lookalike@my' . $dev->host, 'password' => 'secret-password-123']));
        $userModel->save(new User(['username' => 'real', 'email' => 'real@example.com', 'password' => 'secret-password-123']));

        $emails = array_map(static fn (User $user): ?string => $user->email, $userModel->findDevUsers());

        $this->assertSame([$dev->email('superadmin'), $dev->email('admin'), $dev->email('customer')], $emails);
    }

    public function testTheSeederGrantsNothingToAnAccountItDidNotCreate(): void
    {
        $dev       = config(Dev::class);
        $userModel = model(UserModel::class);

        // Registered on the dev host before the seeder ran
        $userModel->save(new User(['username' => 'someone', 'email' => $dev->email('superadmin'), 'password' => 'secret-password-123']));
        $registered = $userModel->findById($userModel->getInsertID());
        $this->assertInstanceOf(User::class, $registered);
        $registered->addGroup('customer');

        $this->devUsersSeeder()->run();

        $account = $userModel->findByCredentials(['email' => $dev->email('superadmin')]);
        $this->assertInstanceOf(User::class, $account);
        $this->assertSame((int) $registered->id, (int) $account->id);
        $this->assertSame(['customer'], $account->getGroups());

        // Nor is it offered for one-click login
        $emails = array_map(static fn (User $user): ?string => $user->email, $userModel->findDevUsers());
        $this->assertNotContains($dev->email('superadmin'), $emails);
        $this->assertContains($dev->email('admin'), $emails);
    }

    public function testADevUserHasAnAddressWithATopLevelDomain(): void
    {
        $dev = config(Dev::class);

        $dev->host = 'localhost';
        $this->assertSame('customer@localhost.test', $dev->email('customer'));

        $dev->host = 'myshop.test';
        $this->assertSame('customer@myshop.test', $dev->email('customer'));

        $dev->host = '127.0.0.1';
        $this->assertSame('customer@127.0.0.1.test', $dev->email('customer'));
    }

    public function testTheDevCustomerCanOpenTheAccount(): void
    {
        config(Dev::class)->host = 'localhost';

        $this->devUsersSeeder()->run();

        $customer = $this->devUser('customer@localhost.test');

        $this->actingAs($customer)->get('account')->assertOK();
    }

    public function testAnAddressNoCustomerCanHaveIsForbiddenNotAServerError(): void
    {
        $userModel = model(UserModel::class);
        $userModel->save(new User(['username' => 'dotless', 'email' => 'dotless@localhost', 'password' => 'secret-password-123', 'active' => true]));
        $user = $userModel->findById($userModel->getInsertID());
        $this->assertInstanceOf(User::class, $user);
        $user->addGroup('customer');

        $this->expectException(AccountException::class);
        $this->expectExceptionCode(403);

        $this->actingAs($user)->get('account');
    }

    public function testTheSeederRenamesTheOldDotlessDevUsers(): void
    {
        config(Dev::class)->host = 'localhost';
        $userModel               = model(UserModel::class);

        $userModel->save(new User(['username' => 'customer', 'email' => 'customer@localhost', 'password' => 'secret-password-123', 'active' => true]));
        $old = $userModel->findById($userModel->getInsertID());
        $this->assertInstanceOf(User::class, $old);
        $old->addGroup('customer');

        // An account in another group on the old address stays as it is
        $userModel->save(new User(['username' => 'other', 'email' => 'admin@localhost', 'password' => 'secret-password-123', 'active' => true]));

        $this->devUsersSeeder()->run();
        $this->devUsersSeeder()->run();

        $renamed = $this->devUser('customer@localhost.test');
        $this->assertSame((int) $old->id, (int) $renamed->id);
        $this->assertContains('customer@localhost.test', array_map(static fn (User $user): ?string => $user->email, $userModel->findDevUsers()));
        $this->assertNull($userModel->findByCredentials(['email' => 'customer@localhost']));
        $this->assertInstanceOf(User::class, $userModel->findByCredentials(['email' => 'admin@localhost']));
        $this->assertInstanceOf(User::class, $userModel->findByCredentials(['email' => 'admin@localhost.test']));
    }

    private function devUser(string $email): User
    {
        $user = model(UserModel::class)->findByCredentials(['email' => $email]);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * The seeder as if dev login were enabled (the tests do not run in
     * development).
     */
    private function devUsersSeeder(): DevUsersSeeder
    {
        return new class (config(Database::class)) extends DevUsersSeeder {
            protected function enabled(): bool
            {
                return true;
            }
        };
    }
}
