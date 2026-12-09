<?php

declare(strict_types=1);

namespace Tests\Database\Mail;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use IgniterShop\Core\Config\Texts;
use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Mail\Contracts\EmailLinkProviderInterface;
use IgniterShop\Pages\Libraries\EmailLinks;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Users\Models\UserModel;
use RuntimeException;
use stdClass;

/**
 * The optional signature, help line, social link and footer links of
 * customer e-mails.
 *
 * @internal
 */
final class EmailExtrasTest extends DatabaseTestCase
{
    private const string TEXTS = 'Tests\Support\Texts\Signature';

    /**
     * @var list<string>
     */
    private array $namespaces = [];

    protected function tearDown(): void
    {
        foreach ($this->namespaces as $namespace) {
            service('autoloader')->removeNamespace($namespace);
        }

        $this->namespaces = [];
        Factories::reset('config');
        Services::resetSingle('language');

        parent::tearDown();
    }

    public function testACustomerEmailWithNoSettingsHasNoExtras(): void
    {
        $html = $this->frame(true);

        foreach (['data-mail-signature', 'data-mail-help', 'data-mail-links', 'Questions?', 'Máte otázky'] as $marker) {
            $this->assertStringNotContainsString($marker, $html);
        }
    }

    public function testTheSignatureEndsACustomerEmailOnly(): void
    {
        $this->withTexts();

        $customer = $this->frame(true);
        $this->assertStringContainsString('data-mail-signature', $customer);
        $this->assertStringContainsString('Thank you for your trust,', $customer);
        $this->assertStringContainsString('Jane &amp; Joe', $customer);
        $this->assertStringContainsString("font-family: 'Brush Script MT', 'Segoe Script', cursive;", $customer);
        $this->assertStringContainsString('Made by Demo', $customer);
        $this->assertGreaterThan(strpos($customer, '<p>C</p>'), strpos($customer, 'data-mail-signature'));

        $this->assertStringNotContainsString('data-mail-signature', $this->frame(false));
    }

    public function testTheSignatureIsTranslated(): void
    {
        $this->withTexts();

        $html = $this->frame(true, Locales::second());

        $this->assertStringContainsString(lang('Mail.email.signature.name', [], Locales::second()), $html);
        $this->assertStringNotContainsString('Jane', $html);
    }

    public function testASignatureOfOnlyBlankLinesIsNone(): void
    {
        $this->withTexts('BlankSignature', 'Tests\Support\Texts\BlankSignature');

        $html = $this->frame(true);

        $this->assertStringNotContainsString('data-mail-signature', $html);
        $this->assertStringNotContainsString('<p style="margin: 0 0 4px;"></p>', $html);
    }

    public function testTheHelpLineAndTheSocialLinkSitUnderTheCard(): void
    {
        $this->withTexts();

        $html = $this->withConfig(['emailHelpLine' => true, 'emailSocialUrl' => 'https://example.com/shop?a=1&b=2'], fn (): string => $this->frame(true));

        $this->assertStringContainsString('data-mail-help', $html);
        $this->assertStringContainsString(lang('Mail.email.helpLine'), $html);
        $this->assertStringContainsString('Follow us</a>', $html);
        $this->assertStringContainsString('href="' . esc('https://example.com/shop?a=1&b=2', 'attr') . '"', $html);
        $this->assertGreaterThan(strpos($html, '</table>'), strpos($html, 'data-mail-help'));
        $this->assertStringNotContainsString('data-mail-help', $this->withConfig(['emailHelpLine' => true], fn (): string => $this->frame(false)));
    }

    public function testTheHelpRowUsesTheThemesMutedColour(): void
    {
        $html = $this->withConfig(['emailHelpLine' => true, 'emailMutedColor' => '#8a7a6e'], fn (): string => $this->frame(true));

        $this->assertMatchesRegularExpression('#color: \#8a7a6e;">\s*(?:<!--[^>]*-->\s*)?<p style="margin: 16px 0 0;[^>]*data-mail-help#', $html);
    }

    public function testASocialLinkNeedsALabelAndAnHttpAddress(): void
    {
        $this->assertStringNotContainsString('data-mail-help', $this->withConfig(['emailSocialUrl' => 'https://example.com'], fn (): string => $this->frame(true)));

        $this->withTexts();
        $this->assertStringNotContainsString('data-mail-help', $this->withConfig(['emailSocialUrl' => 'javascript:alert(1)'], fn (): string => $this->frame(true)));
    }

    public function testThePagesBecomeLinksInTheFooterWhenTheyExistAndTheSettingIsOn(): void
    {
        $this->publishPage('terms', 'Terms and conditions', 'terms-and-conditions');
        $this->publishPage('contact', 'Contact', 'contact');
        // The returns page is not published, so it has no link.

        $off = $this->frame(true);
        $this->assertStringNotContainsString('data-mail-links', $off);

        $on = $this->withConfig(['emailFooterLinks' => true], fn (): string => $this->frame(true));
        $this->assertStringContainsString('data-mail-links', $on);
        $this->assertStringContainsString('>Terms and conditions (' . Locales::default() . ')</a>', $on);
        $this->assertStringContainsString('>Contact (' . Locales::default() . ')</a>', $on);
        $this->assertStringContainsString(esc(url_to('page', 'terms-and-conditions'), 'attr'), $on);
        $this->assertStringNotContainsString('data-mail-links', $this->withConfig(['emailFooterLinks' => true], fn (): string => $this->frame(false)));
    }

    public function testThePageLinksUseTheSlugAndRouteOfTheEmailsLanguage(): void
    {
        $second = Locales::second();
        $this->publishPage('terms', 'Terms', 'terms-default', [Locales::default() => 'terms-default', $second => 'terms-second']);

        $html = $this->withConfig(['emailFooterLinks' => true], fn (): string => $this->frame(true, $second));

        $url = url_to(ShopLocales::routeName($second, 'page'), 'terms-second');
        $this->assertStringContainsString('href="' . esc($url, 'attr') . '"', $html);
        $this->assertStringContainsString('>Terms (' . $second . ')</a>', $html);
        $this->assertStringNotContainsString('terms-default', $html);
    }

    public function testAccountEmailsToACustomerGetTheExtrasAndTheStaffInviteDoesNot(): void
    {
        $views = [
            'IgniterShop\Users\Views\Email\magic_link_email'     => ['token' => 'abc'],
            'IgniterShop\Users\Views\Email\email_activate_email' => ['code' => '123456'],
            'IgniterShop\Users\Views\Email\staff_invite_email'   => ['link' => 'https://example.com/invite', 'days' => 3],
        ];

        $customer = fake(UserModel::class);
        $customer->addGroup('customer');

        foreach ($views as $view => $data) {
            $html = $this->accountMail($view, $data, $customer);

            if (str_ends_with($view, 'staff_invite_email')) {
                $this->assertStringNotContainsString('data-mail-help', $html, $view);
            } else {
                $this->assertStringContainsString('data-mail-help', $html, $view);
            }
        }
    }

    public function testAStaffAccountsEmailsNeverGetTheExtras(): void
    {
        $staff = fake(UserModel::class);
        $staff->addGroup('admin');

        $this->assertStringNotContainsString('data-mail-help', $this->accountMail('IgniterShop\Users\Views\Email\magic_link_email', ['token' => 'abc'], $staff));
        $this->assertStringNotContainsString('data-mail-help', $this->accountMail('IgniterShop\Users\Views\Email\email_2fa_email', ['code' => '123456'], $staff));
        $this->assertStringNotContainsString('data-mail-help', $this->accountMail('IgniterShop\Users\Views\Email\email_activate_email', ['code' => '123456'], $staff));
    }

    public function testTheSignInCodeEmailIsNotACustomerEmail(): void
    {
        // The code e-mail goes only to staff (StaffEmail2FA), so the view does not ask for the extras
        $customer = fake(UserModel::class);
        $customer->addGroup('customer');

        $this->assertStringNotContainsString('data-mail-help', $this->accountMail('IgniterShop\Users\Views\Email\email_2fa_email', ['code' => '123456'], $customer));
    }

    public function testALinkNeedsALabelAndAnAddressOfTheRightKind(): void
    {
        $provider = new class () implements EmailLinkProviderInterface {
            /**
             * @return list<array<string, mixed>>
             */
            public function links(string $locale): array
            {
                return [
                    ['label' => '', 'url' => 'https://example.com/empty-label'],
                    ['label' => '  ', 'url' => 'https://example.com/blank-label'],
                    ['label' => 'No address', 'url' => ''],
                    ['label' => 'Array', 'url' => ['x']],
                    ['url' => 'https://example.com/no-label'],
                    ['label' => 'Fine', 'url' => 'https://example.com/fine'],
                ];
            }
        };

        $html = $this->withConfig(['emailFooterLinks' => true, 'linkProviders' => [$provider::class]], fn (): string => $this->frame(true));

        foreach (['empty-label', 'blank-label', 'no-label'] as $dropped) {
            $this->assertStringNotContainsString($dropped, $html);
        }

        $this->assertStringContainsString('>Fine</a>', $html);
    }

    public function testOnlyABooleanTrueMakesAnEmailACustomerEmail(): void
    {
        foreach (['yes', 1, '1', []] as $value) {
            $html = $this->withConfig(['emailHelpLine' => true], static fn (): string => view('IgniterShop\Mail\Views\Email\frame', [
                'subject' => 'S', 'locale' => Locales::default(), 'brand' => null, 'content' => '<p>C</p>',
                'action'  => null, 'footer' => null, 'footerHtml' => null, 'width' => null, 'customer' => $value,
            ], ['saveData' => false]));

            $this->assertStringNotContainsString('data-mail-help', $html, var_export($value, true));
        }
    }

    public function testAPageLinkOfALanguageThatIsNoLongerOfferedUsesTheDefaultLanguage(): void
    {
        $second = Locales::second();
        $this->publishPage('terms', 'Terms', 'terms-default', [Locales::default() => 'terms-default', $second => 'terms-second']);
        $this->db->table('settings')->where('class', 'IgniterShop\\Languages\\Config\\Languages')->delete();
        setting('Languages.enabled', []);

        $html = $this->withConfig(['emailFooterLinks' => true], fn (): string => $this->frame(true, $second));

        $this->assertStringContainsString('terms-default', $html);
        $this->assertStringNotContainsString('terms-second', $html);
        $this->assertStringContainsString('>Terms (' . Locales::default() . ')</a>', $html);
    }

    public function testThePagesProviderIsRegistered(): void
    {
        $classes = array_map(static fn (array|string $entry): string => is_array($entry) ? $entry['class'] : $entry, config(Mail::class)->linkProviders);

        $this->assertContains(EmailLinks::class, $classes);
    }

    public function testABrokenProviderIsSkippedAndTheOthersStillCount(): void
    {
        $throwing = new class () implements EmailLinkProviderInterface {
            public function links(string $locale): array
            {
                throw new RuntimeException('provider down');
            }
        };
        $fine = new class () implements EmailLinkProviderInterface {
            public function links(string $locale): array
            {
                return [['label' => 'Blog', 'url' => 'https://example.com/blog']];
            }
        };

        $html = $this->withConfig(
            ['emailFooterLinks' => true, 'linkProviders' => [stdClass::class, $throwing::class, $fine::class, 'No\\Such\\Provider']],
            fn (): string => $this->frame(true),
        );

        $this->assertStringContainsString('>Blog</a>', $html);
    }

    public function testAProviderOfItsOwnAddsLinks(): void
    {
        $provider = new class () implements EmailLinkProviderInterface {
            public function links(string $locale): array
            {
                return [['label' => 'Blog', 'url' => 'https://example.com/blog'], ['label' => 'Bad', 'url' => 'javascript:x']];
            }
        };

        $html = $this->withConfig(['emailFooterLinks' => true, 'linkProviders' => [$provider::class]], fn (): string => $this->frame(true));

        $this->assertStringContainsString('>Blog</a>', $html);
        $this->assertStringNotContainsString('Bad', $html);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function accountMail(string $view, array $data, object $user): string
    {
        $who = ['user' => $user, 'ipAddress' => '127.0.0.1', 'userAgent' => 'Test', 'date' => '2026-12-09'];

        return $this->withConfig(['emailHelpLine' => true], static fn (): string => view($view, $data + $who, ['saveData' => false]));
    }

    private function frame(bool $customer, ?string $locale = null): string
    {
        return view('IgniterShop\Mail\Views\Email\frame', [
            'subject'  => 'S', 'locale' => $locale ?? Locales::default(), 'brand' => null, 'content' => '<p>C</p>',
            'action'   => ['url' => 'https://example.com/a', 'label' => 'A'], 'footer' => 'F', 'footerHtml' => null, 'width' => null,
            'customer' => $customer,
        ], ['saveData' => false]);
    }

    /**
     * Language lines for the signature and the social label, as a shop
     * would put them in its own Language folder.
     */
    private function withTexts(string $folder = 'Signature', string $namespace = self::TEXTS): void
    {
        $this->namespaces[] = $namespace;
        service('autoloader')->addNamespace($namespace, rtrim(SUPPORTPATH, '\\/') . '/Texts/' . $folder);

        $config            = new Texts();
        $config->overrides = [$namespace];
        Factories::injectMock('config', Texts::class, $config);
        Services::resetSingle('language');
    }

    /**
     * @param array<string, string>|null $slugs slug per locale, default: the same everywhere
     */
    private function publishPage(string $code, string $title, string $slug, ?array $slugs = null): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('pages')->insert(['code' => $code, 'is_published' => 1, 'show_in_footer' => 0, 'position' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $id = (int) $this->db->insertID();

        foreach ([Locales::default(), Locales::second()] as $locale) {
            $this->db->table('page_translations')->insert(['page_id' => $id, 'locale' => $locale, 'title' => $title . ' (' . $locale . ')', 'slug' => $slugs[$locale] ?? $slug, 'body' => 'Text', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /**
     * @template T
     *
     * @param array<string, mixed> $values Config\Mail properties
     * @param callable(): T        $run
     *
     * @return T
     */
    private function withConfig(array $values, callable $run): mixed
    {
        $config = config(Mail::class);
        $before = [];

        foreach ($values as $property => $value) {
            $before[$property]   = $config->{$property};
            $config->{$property} = $value;
        }

        try {
            return $run();
        } finally {
            foreach ($before as $property => $value) {
                $config->{$property} = $value;
            }
        }
    }
}
