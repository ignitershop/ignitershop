<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Account\Config\Account as AccountConfig;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Testing\DatabaseTestCase;
use Tests\Support\Account\AccountFixtures;
use Tests\Support\Users\SessionFixtures;

/**
 * account/profile: details, marketing consent and the password.
 *
 * @internal
 */
final class ProfileTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use FeatureTestTrait;
    use SessionFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->setUpAccountServices();
        $this->user = $this->makeCustomerUser('jana@example.com');
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        $this->tearDownAccountServices();

        parent::tearDown();
    }

    public function testShowsTheEmailReadOnly(): void
    {
        $result = $this->get('account/profile');

        $result->assertOK();
        $this->assertStringContainsString('id="account-email" value="' . esc('jana@example.com', 'attr') . '" readonly', (string) $result->response()->getBody());
        $result->assertSee(lang('Account.profile.emailNote'));
        $result->assertSee(lang('Account.consent.notGranted'));
    }

    public function testUpdatesTheDetails(): void
    {
        $this->post('account/profile', $this->withCsrf([
            'first_name'   => ' Jana ',
            'last_name'    => 'Nováková',
            'phone'        => '+1 202 555 0123',
            'company_name' => 'Demo Ltd',
            'company_id'   => '12345678',
            'tax_id'       => '2020123456',
            'vat_id'       => 'sk2020123456',
            'email'        => 'evil@example.com',
        ]))->assertRedirectTo(url_to('account-profile'));

        $customer = $this->customer();
        $this->assertSame('Jana', $customer->first_name);
        $this->assertSame('Nováková', $customer->last_name);
        $this->assertSame('12345678', $customer->company_id);
        $this->assertSame('SK2020123456', $customer->vat_id);
        // The e-mail is not a profile field.
        $this->assertSame('jana@example.com', $customer->email);

        // Clearing an optional field stores null.
        $this->post('account/profile', $this->withCsrf(['first_name' => 'Jana', 'last_name' => 'Nováková', 'company_id' => '']));
        $this->assertNull($this->customer()->company_id);
    }

    public function testTheBusinessIdsFollowTheBillingCountry(): void
    {
        $this->billingAddressIn('DE');
        $details = ['first_name' => 'Jana', 'last_name' => 'Nováková', 'company_name' => 'Beispiel GmbH', 'company_id' => 'HRB 12345', 'tax_id' => '12/345/67890'];

        // A German company has a German VAT id; the form says what one looks like.
        $this->post('account/profile', $this->withCsrf([...$details, 'vat_id' => 'CZ12345678']));
        $errors = session()->getFlashdata('errors');
        $this->assertIsArray($errors);
        $this->assertSame(['vat_id' => lang('Customers.validation.vat_id_prefixed', ['DE'])], $errors);

        $this->post('account/profile', $this->withCsrf([...$details, 'vat_id' => 'de123456789']))->assertRedirectTo(url_to('account-profile'));
        $this->assertSame(['HRB 12345', '12/345/67890', 'DE123456789'], [$this->customer()->company_id, $this->customer()->tax_id, $this->customer()->vat_id]);

        $this->assertStringContainsString('placeholder="DE123456789"', (string) $this->get('account/profile')->response()->getBody());
    }

    public function testRefusesInvalidDetails(): void
    {
        $this->billingAddressIn('DE');

        $cases = [
            ['first_name' => ''],
            ['company_id' => '1'],
            ['tax_id' => '<12>'],
            ['vat_id' => 'CZ12345678'],
            ['phone' => 'call me'],
        ];

        foreach ($cases as $case) {
            $result = $this->post('account/profile', $this->withCsrf([...['first_name' => 'Jana', 'last_name' => 'Nováková'], ...$case]));

            $result->assertRedirectTo(url_to('account-profile'));
            $errors = session()->getFlashdata('errors');
            $this->assertIsArray($errors, (string) json_encode($case));
            $this->assertArrayHasKey((string) array_key_first($case), $errors);
        }

        $this->assertNull($this->customer()->first_name);
    }

    public function testMarketingConsentIsTimestampedAndCanBeWithdrawn(): void
    {
        $this->post('account/profile/consent', $this->withCsrf(['marketing_consent' => '1']))
            ->assertRedirectTo(url_to('account-profile'));

        $given = $this->customer()->marketing_consent_at;
        $this->assertInstanceOf(Time::class, $given);
        $this->assertLessThan(5, abs(time() - $given->getTimestamp()));

        $this->get('account/profile')->assertSee(lang('Account.consent.grantedAt', [$given->toLocalizedString(lang('App.formats.dateTime'))]));

        $this->post('account/profile/consent', $this->withCsrf());
        $this->assertNull($this->customer()->marketing_consent_at);
    }

    public function testWrongCurrentPasswordIsRefused(): void
    {
        $result = $this->post('account/profile/password', $this->withCsrf([
            'current_password' => 'not-my-password',
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Novy-Sneh-Kopec-73',
        ]));

        $result->assertRedirectTo(url_to('account-profile'));
        $this->assertSame(['current_password' => lang('Account.password.wrongCurrent')], session()->getFlashdata('errors'));
        $this->assertTrue($this->passwordWorks($this->password));
        // No password is kept as old input in the session.
        $this->assertNull(session('_ci_old_input'));
    }

    public function testWeakOrMismatchedNewPasswordIsRefused(): void
    {
        foreach (['short', 'password123', 'jana@example.com1'] as $weak) {
            $this->post('account/profile/password', $this->withCsrf([
                'current_password' => $this->password,
                'password'         => $weak,
                'password_confirm' => $weak,
            ]));

            $errors = session()->getFlashdata('errors');
            $this->assertIsArray($errors);
            $this->assertArrayHasKey('password', $errors, $weak);
        }

        $this->post('account/profile/password', $this->withCsrf([
            'current_password' => $this->password,
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Iny-Sneh-Kopec-73',
        ]));
        $this->assertArrayHasKey('password_confirm', (array) session()->getFlashdata('errors'));

        $this->assertTrue($this->passwordWorks($this->password));
    }

    public function testChangesThePassword(): void
    {
        $this->post('account/profile/password', $this->withCsrf([
            'current_password' => $this->password,
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Novy-Sneh-Kopec-73',
        ]))->assertRedirectTo(url_to('account-profile'));

        $this->assertSame(lang('Account.password.changed'), session()->getFlashdata('message'));
        $this->assertTrue($this->passwordWorks('Novy-Sneh-Kopec-73'));
        $this->assertFalse($this->passwordWorks($this->password));
    }

    public function testChangingThePasswordEndsTheOtherSessionsButKeepsThisOne(): void
    {
        $other = $this->sessionOf($this->user);
        $mine  = $this->sessionOf($this->user);
        $token = config('Security')->tokenName;
        $hash  = bin2hex(random_bytes(16));

        // The request reads who is logged in from the session it carries
        Services::resetSingle('auth');
        Services::resetSingle('security');

        $this->withSession([...$mine, $token => $hash])->post('account/profile/password', [
            'current_password' => $this->password,
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Novy-Sneh-Kopec-73',
            $token             => $hash,
        ])->assertRedirectTo(url_to('account-profile'));

        $this->assertSame(lang('Account.password.changed'), session()->getFlashdata('message'));
        $this->assertTrue($this->loggedInWith($_SESSION));
        $this->assertFalse($this->loggedInWith($other));
    }

    public function testPasswordChangesAreRateLimited(): void
    {
        $limit = config(AccountConfig::class)->sensitiveAttemptsPerMinute;

        for ($i = 0; $i < $limit; $i++) {
            $this->post('account/profile/password', $this->withCsrf(['current_password' => 'wrong']))->assertRedirect();
        }

        $this->post('account/profile/password', $this->withCsrf(['current_password' => 'wrong']))->assertStatus(429);
    }

    private function billingAddressIn(string $country): void
    {
        (new CustomerService())->addAddress((int) $this->customer()->id, [
            'type' => 'billing', 'name' => 'Jana Nováková', 'street' => 'Hauptstraße 1', 'city' => 'Berlin', 'zip' => '10115', 'country_code' => $country,
        ]);
    }

    private function customer(): Customer
    {
        $customer = model(CustomerModel::class, false)->findByUserId((int) $this->user->id);

        if (! $customer instanceof Customer) {
            // The first account page creates it.
            $this->get('account');
            $customer = model(CustomerModel::class, false)->findByUserId((int) $this->user->id);
        }

        $this->assertInstanceOf(Customer::class, $customer);

        return $customer;
    }

    private function passwordWorks(string $password): bool
    {
        return auth('session')->getAuthenticator()->check(['email' => 'jana@example.com', 'password' => $password])->isOK();
    }
}
