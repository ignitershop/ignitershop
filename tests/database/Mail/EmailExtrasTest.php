<?php

declare(strict_types=1);

namespace Tests\Database\Mail;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use IgniterShop\Core\Config\Texts;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Mail\Contracts\EmailLinkProviderInterface;
use IgniterShop\Mail\Libraries\EmailExtras;
use IgniterShop\Pages\Libraries\EmailLinks;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use InvalidArgumentException;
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

    protected function tearDown(): void
    {
        service('autoloader')->removeNamespace(self::TEXTS);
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

    public function testASignatureWithOnlyAnEmptyLineIsNone(): void
    {
        $this->assertStringNotContainsString('data-mail-signature', $this->frame(true));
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
        $this->assertStringContainsString('>Terms and conditions</a>', $on);
        $this->assertStringContainsString('>Contact</a>', $on);
        $this->assertStringContainsString(esc(url_to('page', 'terms-and-conditions'), 'attr'), $on);
        $this->assertStringNotContainsString('data-mail-links', $this->withConfig(['emailFooterLinks' => true], fn (): string => $this->frame(false)));
    }

    public function testThePagesProviderIsRegistered(): void
    {
        $classes = array_map(static fn (array|string $entry): string => is_array($entry) ? $entry['class'] : $entry, config(Mail::class)->linkProviders);

        $this->assertContains(EmailLinks::class, $classes);
    }

    public function testAProviderMustImplementTheContract(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->withConfig(['emailFooterLinks' => true, 'linkProviders' => [stdClass::class]], static fn (): string => (new EmailExtras())->footerLinks('en'));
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
    private function withTexts(): void
    {
        service('autoloader')->addNamespace(self::TEXTS, rtrim(SUPPORTPATH, '\\/') . '/Texts/Signature');

        $config            = new Texts();
        $config->overrides = [self::TEXTS];
        Factories::injectMock('config', Texts::class, $config);
        Services::resetSingle('language');
    }

    private function publishPage(string $code, string $title, string $slug): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('pages')->insert(['code' => $code, 'is_published' => 1, 'show_in_footer' => 0, 'position' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $id = (int) $this->db->insertID();

        foreach ([Locales::default(), Locales::second()] as $locale) {
            $this->db->table('page_translations')->insert(['page_id' => $id, 'locale' => $locale, 'title' => $title, 'slug' => $slug, 'body' => 'Text', 'created_at' => $now, 'updated_at' => $now]);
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
