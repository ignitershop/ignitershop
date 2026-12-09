<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use Config\Encryption;
use IgniterShop\Mail\Services\MailSettings;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * @internal
 */
final class AdminMailTest extends AdminFeatureTestCase
{
    private string $originalKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalKey             = config(Encryption::class)->key;
        config(Encryption::class)->key = 'test-key-for-mail-secrets-0123456789';
        Services::resetSingle('encrypter');
        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        config(Encryption::class)->key = $this->originalKey;
        Services::resetSingle('encrypter');
        Services::resetSingle('settings');
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/mail')->assertRedirect();

        $this->postAs($this->admin(), 'admin/mail', ['provider' => 'smtp', 'host' => 'evil.example.com', 'port' => '25', 'encryption' => 'none']);
        $this->assertSame('env', (new MailSettings())->providerId());
    }

    public function testSuperadminSeesTheProviders(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/mail');

        $result->assertOK();
        $result->assertSee(lang('Mail.title'));
        $result->assertSee(lang('Mail.providers.google_workspace.label'));
        $result->assertSee(lang('Mail.providers.env.description'));
    }

    public function testChangingTheProviderOverHtmxReturnsItsFields(): void
    {
        $result = $this->withHeaders(['HX-Request' => 'true'])->actingAs($this->userInGroup('superadmin'))->get('admin/mail?provider=google_workspace');

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        // Only the connection card, not the page
        $this->assertStringContainsString('<div id="mail-connection">', $body);
        $this->assertStringNotContainsString('<html', $body);
        $this->assertStringContainsString('name="heloHostname"', $body);
        $this->assertStringNotContainsString('name="host"', $body);
    }

    public function testSuperadminSavesGoogleWorkspaceRelay(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/mail', [
            'provider' => 'google_workspace', 'heloHostname' => 'shop.example.com', 'fromEmail' => 'noreply@example.com', 'replyTo' => 'info@example.com',
        ]);

        $result->assertRedirectTo(url_to('admin-mail'));
        Services::resetSingle('settings');
        $settings = new MailSettings();
        $this->assertSame('google_workspace', $settings->providerId());
        $this->assertSame('shop.example.com', $settings->connection()['heloHostname']);
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
    }

    public function testInvalidSettingsAreShownAgain(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/mail', [
            'provider' => 'smtp', 'host' => 'not a host', 'port' => '99999', 'encryption' => 'tls', 'password' => 'typed-secret',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Mail.formHasErrors'));
        $result->assertSee(lang('Mail.validation.host'));
        // A typed password is never echoed back
        $this->assertStringNotContainsString('typed-secret', (string) $result->response()->getBody());
        $this->assertSame('env', (new MailSettings())->providerId());
    }

    public function testTestEmailIsSentWithTheSavedSettings(): void
    {
        $mock = new MockEmail(config(Email::class));
        Services::injectMock('email', $mock);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->userInGroup('superadmin'), 'admin/mail/test', ['to' => 'owner@example.com']);

        $result->assertOK();
        $result->assertSee(lang('Mail.test.sent', ['owner@example.com']));
        $this->assertSame(['owner@example.com'], $mock->archive['recipients']);
        $this->assertSame(lang('Mail.test.subject'), $mock->archive['subject']);
    }

    public function testTestEmailNeedsARecipient(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/mail/test', ['to' => 'nope']);

        $result->assertRedirectTo(url_to('admin-mail'));
        $result->assertSessionHas('error');
    }
}
