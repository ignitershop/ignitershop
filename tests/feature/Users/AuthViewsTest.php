<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Testing\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The auth pages use the storefront views, not Shield's Bootstrap/CDN ones.
 *
 * @internal
 */
final class AuthViewsTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        // These pages sit behind the auth rate limit; a shared throttler
        // still counts the requests of the test before (e.g. logins).
        Services::resetSingle('throttler');
    }

    /**
     * The e-mail label is the platform's own text, spelled the Slovak way
     * ("E-mailová adresa"), not Shield's "Emailová adresa".
     */
    public function testSlovakSignInSpellsTheEmailLabelWithAHyphen(): void
    {
        $locale = service('language')->getLocale();
        $slovak = static function (): void {
            service('request')->setLocale('sk');
            service('language')->setLocale('sk');
        };

        Events::on('post_controller_constructor', $slovak);

        try {
            $result = $this->get('login');
        } finally {
            Events::removeListener('post_controller_constructor', $slovak);
            service('language')->setLocale($locale);
        }

        $result->assertOK();
        // esc() writes the accent as an entity
        $body = html_entity_decode($result->getBody());

        $this->assertStringContainsString('E-mailová adresa', $body);
        $this->assertStringNotContainsString('Emailová adresa', $body);
    }

    /**
     * @param list<string> $inputs
     */
    #[DataProvider('providePagesRender')]
    public function testPagesRender(string $path, array $inputs): void
    {
        $result = $this->get($path);

        $result->assertOK();
        $this->assertStringContainsString('name="' . csrf_token() . '"', $result->getBody());

        foreach ($inputs as $input) {
            $result->assertSee($input);
        }

        $this->assertNoCdn($result->getBody());
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function providePagesRender(): iterable
    {
        yield 'login' => ['login', ['name="email"', 'name="password"', 'autocomplete="current-password"', 'name="remember"']];

        yield 'register' => ['register', ['name="email"', 'name="username"', 'name="password"', 'name="password_confirm"', 'autocomplete="new-password"']];

        yield 'magic link' => ['login/magic-link', ['name="email"', 'autocomplete="email"']];
    }

    public function testLoginLinksToMagicLinkAndRegister(): void
    {
        $result = $this->get('login');

        $result->assertSee(url_to('magic-link'));
        $result->assertSee(url_to('register'));
    }

    public function testLabelsAreTiedToInputs(): void
    {
        $body = $this->get('register')->getBody();

        foreach (['register-email', 'register-username', 'register-password', 'register-password-confirm'] as $id) {
            $this->assertStringContainsString('for="' . $id . '"', $body);
            $this->assertStringContainsString('id="' . $id . '"', $body);
        }
    }

    public function testActionViewsRender(): void
    {
        $views = config('Auth')->views;
        $user  = new User(['username' => 'demo', 'email' => 'demo@example.com']);

        $twoFactor = $this->render($views['action_email_2fa'], ['user' => $user]);
        $this->assertStringContainsString('name="email"', $twoFactor);
        $this->assertStringContainsString('value="demo@example.com"', $twoFactor);

        $this->assertStringContainsString('autocomplete="one-time-code"', $this->render($views['action_email_2fa_verify']));
        $this->assertStringContainsString('autocomplete="one-time-code"', $this->render($views['action_email_activate_show']));
        $this->assertStringContainsString(lang('Auth.checkYourEmail'), $this->render($views['magic-link-message']));

        foreach (['action_email_2fa', 'action_email_2fa_verify', 'action_email_activate_show', 'magic-link-message'] as $key) {
            $this->assertNoCdn($this->render($views[$key], ['user' => $user]));
        }
    }

    public function testTheDetailsUnderAnEmailUsePlatformTextsAndSkipAnEmptyUsername(): void
    {
        $views = config('Auth')->views;
        $data  = ['token' => 'abc', 'ipAddress' => '127.0.0.1', 'userAgent' => 'Agent', 'date' => '2026-11-18 12:00:00'];

        $customer = $this->render($views['magic-link-email'], $data + ['user' => new User(['email' => 'jana@example.com'])]);
        $this->assertStringContainsString(lang('Users.emailDetails.who'), $customer);
        $this->assertStringContainsString(lang('Users.emailDetails.ip') . ': 127.0.0.1', $customer);
        $this->assertStringNotContainsString(lang('Users.emailDetails.username'), $customer);
        $this->assertStringNotContainsString(lang('Auth.emailInfo'), $customer);

        $staff = $this->render($views['magic-link-email'], $data + ['user' => new User(['username' => 'jana'])]);
        $this->assertStringContainsString(lang('Users.emailDetails.username') . ': jana', $staff);
    }

    public function testTheStaffInviteLeavesTheUsernameOutOfTheDetails(): void
    {
        $data = ['link' => 'https://example.com/invite', 'days' => 3, 'ipAddress' => '127.0.0.1', 'userAgent' => 'Agent', 'date' => 'now', 'user' => new User(['username' => 'invitee'])];

        $html = $this->render('IgniterShop\\Users\\Views\\Email\\staff_invite_email', $data);

        $this->assertStringContainsString(lang('Users.emailDetails.ip') . ': 127.0.0.1', $html);
        $this->assertStringNotContainsString(lang('Users.emailDetails.username'), $html);
        $this->assertStringNotContainsString('invitee', $html);
    }

    public function testTheDetailsFollowTheMailTheme(): void
    {
        $views = config('Auth')->views;
        $data  = ['token' => 'abc', 'ipAddress' => '127.0.0.1', 'userAgent' => 'Agent', 'date' => 'now', 'user' => new User(['email' => 'a@example.com'])];

        $default = $this->render($views['magic-link-email'], $data);
        $this->assertStringContainsString('border-top: 1px solid #e7e5e4;', $default);

        $mail   = config(Mail::class);
        $before = [$mail->emailBorderColor, $mail->emailMutedColor];

        $mail->emailBorderColor = '#e8dccb';
        $mail->emailMutedColor  = '#8a7a6e';

        try {
            $themed = $this->render($views['magic-link-email'], $data);
        } finally {
            [$mail->emailBorderColor, $mail->emailMutedColor] = $before;
        }

        $this->assertStringContainsString('border-top: 1px solid #e8dccb;', $themed);
        $this->assertStringContainsString('color: #8a7a6e; word-break', $themed);
        $this->assertStringContainsString('color: #8a7a6e;', $themed);
    }

    public function testEmailsAreInlineStyled(): void
    {
        $views = config('Auth')->views;
        $data  = [
            'user'      => new User(['username' => 'demo']),
            'code'      => '123456',
            'token'     => 'abc',
            'ipAddress' => '127.0.0.1',
            'userAgent' => '<script>agent</script>',
            'date'      => '2026-11-18 12:00:00',
        ];

        foreach (['action_email_2fa_email', 'action_email_activate_email', 'magic-link-email'] as $key) {
            $html = $this->render($views[$key], $data);

            $this->assertStringNotContainsString('<link', $html);
            $this->assertStringNotContainsString('<style', $html);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringContainsString('&lt;script&gt;agent', $html);
            $this->assertNoCdn($html);
        }

        $this->assertStringContainsString('123456', $this->render($views['action_email_activate_email'], $data));
        $this->assertStringContainsString('?token=abc', $this->render($views['magic-link-email'], $data));
    }

    /**
     * The self-hosted Alpine build is called cdn.min.js, so look for CDN
     * hosts, not for the bare word.
     */
    private function assertNoCdn(string $html): void
    {
        foreach (['://cdn.', 'jsdelivr', 'unpkg', 'bootstrap', 'CodeIgniter\\Shield\\Views'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $html);
        }

        preg_match_all('/(?:src|href)="(https?:\/\/[^"]+)"/i', $html, $matches);
        $host = parse_url(base_url(), PHP_URL_HOST);

        foreach ($matches[1] as $url) {
            $this->assertSame($host, parse_url($url, PHP_URL_HOST), $url);
        }
    }

    /**
     * Renders with a fresh renderer. The shared one keeps layout and section
     * state after a direct render, which broke later HTTP tests in random order.
     *
     * @param array<string, mixed> $data
     */
    private function render(string $name, array $data = []): string
    {
        return single_service('renderer')->setData($data, 'raw')->render($name);
    }
}
