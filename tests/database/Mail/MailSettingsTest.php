<?php

declare(strict_types=1);

namespace Tests\Database\Mail;

use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use Config\Email as EmailConfig;
use Config\Encryption;
use IgniterShop\Mail\Config\Mail as MailConfig;
use IgniterShop\Mail\Libraries\Mailer;
use IgniterShop\Mail\Services\MailSettings;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class MailSettingsTest extends DatabaseTestCase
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

    public function testDefaultsToTheEnvProvider(): void
    {
        $settings = new MailSettings();
        $email    = config(EmailConfig::class);

        $this->assertSame('env', $settings->providerId());

        $config = $settings->emailConfig();
        $this->assertSame($email->fromEmail, $config['fromEmail']);
        $this->assertSame($email->fromName !== '' ? $email->fromName : config(Shop::class)->name, $config['fromName']);
        $this->assertArrayNotHasKey('SMTPHost', $config);
    }

    public function testTheEnvProviderTakesTheGreetingFromTheEnvironment(): void
    {
        // mail.heloHostname in .env sets Config\Mail, which the settings fall back to
        $mail               = config(MailConfig::class);
        $original           = $mail->heloHostname;
        $mail->heloHostname = 'shop.example.com';

        try {
            $config = (new MailSettings())->emailConfig();
        } finally {
            $mail->heloHostname = $original;
        }

        $this->assertSame('shop.example.com', $config['heloHostname']);
        $this->assertArrayNotHasKey('SMTPHost', $config);
    }

    public function testAnUnknownStoredProviderFallsBackToEnv(): void
    {
        service('settings')->set('Mail.provider', 'carrier-pigeon');

        $this->assertSame('env', (new MailSettings())->providerId());
    }

    public function testSavesGoogleWorkspaceRelayAndBuildsItsConfig(): void
    {
        $settings = new MailSettings();
        $settings->save($settings->normalize([
            'provider'     => 'google_workspace',
            'heloHostname' => ' Shop.Example.com ',
            'fromEmail'    => 'noreply@example.com',
            'fromName'     => 'Demo Shop',
            'replyTo'      => 'info@example.com',
        ]));

        $config = (new MailSettings())->emailConfig();

        $this->assertSame('smtp-relay.gmail.com', $config['SMTPHost']);
        $this->assertSame(587, $config['SMTPPort']);
        $this->assertSame('tls', $config['SMTPCrypto']);
        $this->assertSame('shop.example.com', $config['heloHostname']);
        $this->assertSame('noreply@example.com', $config['fromEmail']);
        $this->assertSame('Demo Shop', $config['fromName']);
        $this->assertSame('info@example.com', $config['replyToEmail']);
    }

    public function testThePasswordIsStoredEncryptedAndKeptUntilChanged(): void
    {
        $settings = new MailSettings();
        $settings->save($settings->normalize(['provider' => 'smtp', 'host' => 'smtp.example.com', 'port' => '465', 'encryption' => 'ssl', 'username' => 'shop', 'password' => 'p4ss word']));

        $stored = (string) service('settings')->get('Mail.password');
        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString('p4ss', $stored);
        $this->assertSame('p4ss word', (new MailSettings())->connection()['password']);
        $this->assertTrue((new MailSettings())->formValues()['hasPassword']);
        $this->assertArrayNotHasKey('password', (new MailSettings())->formValues());

        // An empty password field keeps the stored one
        (new MailSettings())->save($settings->normalize(['provider' => 'smtp', 'host' => 'smtp2.example.com', 'port' => '587', 'encryption' => 'tls', 'username' => 'shop']));
        $this->assertSame('p4ss word', (new MailSettings())->connection()['password']);
        $this->assertSame('smtp2.example.com', (new MailSettings())->connection()['host']);

        (new MailSettings())->save($settings->normalize(['provider' => 'smtp', 'host' => 'smtp2.example.com', 'port' => '587', 'encryption' => 'tls', 'username' => 'shop']), true);
        $this->assertSame('', (new MailSettings())->connection()['password']);
    }

    public function testSwitchingProvidersKeepsTheOtherFields(): void
    {
        $settings = new MailSettings();
        $settings->save($settings->normalize(['provider' => 'smtp', 'host' => 'smtp.example.com', 'port' => '2525', 'encryption' => 'none']));
        $settings->save($settings->normalize(['provider' => 'google_workspace', 'heloHostname' => 'shop.example.com']));

        $values = (new MailSettings())->formValues();
        $this->assertSame('google_workspace', $values['provider']);
        $this->assertSame('smtp.example.com', $values['host']);
        $this->assertSame('2525', $values['port']);
    }

    public function testTheAuditEventNeverCarriesThePassword(): void
    {
        $seen     = [];
        $listener = static function (string $group = '', array $before = [], array $after = []) use (&$seen): void {
            $seen = [$group, $before, $after];
        };
        Events::on('settings.saved', $listener);

        try {
            $settings = new MailSettings();
            $settings->save($settings->normalize(['provider' => 'smtp', 'host' => 'smtp.example.com', 'port' => '587', 'encryption' => 'tls', 'username' => 'shop', 'password' => 'top-secret']));
        } finally {
            Events::removeListener('settings.saved', $listener);
        }

        $this->assertSame('Mail', $seen[0]);
        $this->assertSame('', $seen[1]['password']);
        $this->assertSame(MailSettings::MASK, $seen[2]['password']);
        $this->assertStringNotContainsString('top-secret', json_encode($seen, JSON_THROW_ON_ERROR));
    }

    public function testTheEmailServiceUsesTheSettings(): void
    {
        $settings = new MailSettings();
        $settings->save($settings->normalize(['provider' => 'google_workspace', 'heloHostname' => 'shop.example.com', 'replyTo' => 'info@example.com']));

        // Through service discovery, as every mailer gets it
        Services::resetSingle('email');
        $mailer = service('email');

        $this->assertInstanceOf(Mailer::class, $mailer);
        $this->assertSame('smtp-relay.gmail.com', $mailer->SMTPHost);
        $this->assertSame('shop.example.com', $mailer->heloHostname);
        $this->assertSame('info@example.com', $mailer->replyToEmail);
    }
}
