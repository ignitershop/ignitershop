<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Mail\Drivers\EnvProvider;
use IgniterShop\Mail\Drivers\GoogleWorkspaceRelayProvider;
use IgniterShop\Mail\Drivers\SmtpProvider;
use IgniterShop\Mail\Validation\MailRules;

/**
 * @internal
 */
final class MailProvidersTest extends CIUnitTestCase
{
    public function testEnvProviderKeepsConfigEmail(): void
    {
        $provider = new EnvProvider();

        $this->assertSame([], $provider->fields());
        $this->assertSame([], $provider->emailConfig($this->connection(heloHostname: '')));
    }

    public function testEnvProviderPassesTheGreetingFromTheEnvironment(): void
    {
        // mail.heloHostname in .env reaches the settings through Config\Mail
        $config = (new EnvProvider())->emailConfig($this->connection(heloHostname: 'shop.example.com'));

        $this->assertSame(['heloHostname' => 'shop.example.com'], $config);
    }

    public function testGoogleWorkspaceRelayUsesTheRelayWithoutLogin(): void
    {
        $config = (new GoogleWorkspaceRelayProvider())->emailConfig($this->connection(host: 'ignored.example.com', port: 25, encryption: 'none', password: 'left-over'));

        $this->assertSame('smtp', $config['protocol']);
        $this->assertSame('smtp-relay.gmail.com', $config['SMTPHost']);
        $this->assertSame(587, $config['SMTPPort']);
        $this->assertSame('tls', $config['SMTPCrypto']);
        $this->assertSame('', $config['SMTPUser']);
        // No login, so a stored password is not sent
        $this->assertSame('', $config['SMTPPass']);
        $this->assertSame('shop.example.com', $config['heloHostname']);
    }

    public function testGoogleWorkspaceRelayCanLogIn(): void
    {
        $config = (new GoogleWorkspaceRelayProvider())->emailConfig($this->connection(username: 'info@example.com', password: 'app-password'));

        $this->assertSame('info@example.com', $config['SMTPUser']);
        $this->assertSame('app-password', $config['SMTPPass']);
    }

    public function testGoogleWorkspaceRelayRequiresTheGreetingDomain(): void
    {
        $rules = (new GoogleWorkspaceRelayProvider())->rules();

        $this->assertStringStartsWith('required', $rules['heloHostname']);
        $this->assertSame(['heloHostname', 'username', 'password'], (new GoogleWorkspaceRelayProvider())->fields());
    }

    public function testSmtpProviderMapsTheConnection(): void
    {
        $config = (new SmtpProvider())->emailConfig($this->connection(host: 'smtp.example.com', port: 465, encryption: 'ssl', username: 'shop', password: 'secret'));

        $this->assertSame('smtp.example.com', $config['SMTPHost']);
        $this->assertSame(465, $config['SMTPPort']);
        $this->assertSame('ssl', $config['SMTPCrypto']);
        $this->assertSame('shop', $config['SMTPUser']);
        $this->assertSame('secret', $config['SMTPPass']);
        $this->assertSame(10, $config['SMTPTimeout']);
    }

    public function testSmtpProviderWithoutEncryption(): void
    {
        $config = (new SmtpProvider())->emailConfig($this->connection(host: 'mailpit', encryption: 'none'));

        $this->assertSame('', $config['SMTPCrypto']);
    }

    public function testMailHostRule(): void
    {
        $rules = new MailRules();

        foreach (['smtp.example.com', 'mailpit', '192.0.2.10', 'SMTP-relay.Gmail.com', ''] as $host) {
            $this->assertTrue($rules->valid_mail_host($host), $host);
        }

        foreach (['smtp example.com', '-bad.example.com', 'bad-.example.com', 'smtp.example.com:587', 'a..b', 'http://smtp.example.com'] as $host) {
            $error = null;
            $this->assertFalse($rules->valid_mail_host($host, $error), $host);
            $this->assertSame(lang('Mail.validation.host'), $error);
        }
    }

    /**
     * @return array{host: string, port: int, encryption: string, username: string, password: string, heloHostname: string, timeout: int}
     */
    private function connection(string $host = '', int $port = 587, string $encryption = 'tls', string $username = '', string $password = '', string $heloHostname = 'shop.example.com'): array
    {
        return [
            'host'         => $host,
            'port'         => $port,
            'encryption'   => $encryption,
            'username'     => $username,
            'password'     => $password,
            'heloHostname' => $heloHostname,
            'timeout'      => 10,
        ];
    }
}
