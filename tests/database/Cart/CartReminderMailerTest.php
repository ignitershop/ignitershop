<?php

declare(strict_types=1);

namespace Tests\Database\Cart;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Cart\Libraries\CartReminderMailer;
use IgniterShop\Cart\Services\ReminderOptouts;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Cart\ReminderFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * @internal
 */
final class CartReminderMailerTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReminderFixtures;
    use ReturnsFixtures;

    private MockEmail $email;
    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();
        $this->useReminderConfig();

        $this->email = new MockEmail(config(Email::class));
        Services::injectMock('email', $this->email);

        $this->variantId = $this->makeVariant('MAIL-1', 2490);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        Factories::reset('config');
        $this->setSellerEmail(null);
        $this->restoreEncryptionKey();

        parent::tearDown();
    }

    public function testTheReminderListsTheItemsWithSignedLinksAndUnsubscribeHeaders(): void
    {
        $this->setSellerEmail('shop@example.com');
        $cart = $this->abandonedCart($this->variantId);
        db_connect()->table('product_images')->insert([
            'product_id' => $this->grabFromDatabase('product_variants', 'product_id', ['id' => $this->variantId]),
            'path'       => 'ab/ab12cd',
            'width'      => 800,
            'height'     => 600,
            'position'   => 0,
        ]);

        (new CartReminderMailer())->send((int) $cart->id, 1);

        $this->assertSame(['jana@example.com'], (array) $this->email->archive['recipients']);
        $this->assertSame(lang('Cart.reminder.mail.subject', [config(Shop::class)->name], Locales::default()), $this->email->archive['subject']);

        $body = html_entity_decode((string) $this->email->archive['body']);
        $this->assertStringContainsString('Produkt MAIL-1', $body);
        $this->assertStringContainsString(format_money(4980), $body);
        $this->assertMatchesRegularExpression('#<img src="https?://[^"]+/ab/ab12cd-320\.jpg"#', $body);
        $this->assertStringContainsString(lang('Cart.reminder.mail.button'), $body);
        $this->assertMatchesRegularExpression('#cart/restore/' . $cart->public_id . '\?expires=\d+&signature=#', $body);
        $this->assertStringContainsString('cart/unsubscribe/' . ReminderOptouts::hash('jana@example.com') . '?signature=', $body);
        $this->assertStringContainsString('shop@example.com', $body);

        $headers = (array) $this->email->archive['headers'];
        $this->assertMatchesRegularExpression('#^<https?://.+/cart/unsubscribe/[0-9a-f]{64}\?signature=[^>]+>$#', (string) $headers['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
    }

    public function testTheRestoreButtonFollowsTheMailTheme(): void
    {
        $cart   = $this->abandonedCart($this->variantId);
        $config = config(Mail::class);

        $before = [$config->emailAccentColor, $config->emailButtonTextColor, $config->emailFont];

        [$config->emailAccentColor, $config->emailButtonTextColor, $config->emailFont] = ['#b45309', '#fefce8', 'Verdana, sans-serif'];

        try {
            (new CartReminderMailer())->send((int) $cart->id, 1);
        } finally {
            [$config->emailAccentColor, $config->emailButtonTextColor, $config->emailFont] = $before;
        }

        $body = (string) $this->email->archive['body'];
        $this->assertStringContainsString('bgcolor="#b45309"', $body);
        $this->assertMatchesRegularExpression('#font-family: Verdana, sans-serif; font-size: 15px; font-weight: bold; color: \#fefce8;[^>]*data-reminder-restore#', $body);
    }

    public function testTheReminderIsInTheCartsLanguage(): void
    {
        $cart = $this->abandonedCart($this->variantId, locale: Locales::second());

        (new CartReminderMailer())->send((int) $cart->id, 1);

        $this->assertSame(lang('Cart.reminder.mail.subject', [config(Shop::class)->name], Locales::second()), $this->email->archive['subject']);
        $this->assertStringContainsString(lang('Cart.reminder.mail.button', [], Locales::second()), (string) $this->email->archive['body']);
        $this->assertSame(Locales::default(), service('language')->getLocale());
    }

    public function testNothingIsSentWhenTheCartNoLongerQualifies(): void
    {
        $ordered = $this->abandonedCart($this->variantId, 'ordered@example.com');
        db_connect()->table('carts')->where('id', $ordered->id)->update(['order_id' => $this->insertOrderRow('other@example.com')]);

        $unsubscribed = $this->abandonedCart($this->variantId, 'gone@example.com');
        (new ReminderOptouts())->optOut(ReminderOptouts::hash('gone@example.com'));

        (new CartReminderMailer())->send((int) $ordered->id, 1);
        (new CartReminderMailer())->send((int) $unsubscribed->id, 1);

        $this->assertNull($this->email->archive);
    }

    public function testNothingIsSentWhileRemindersAreOff(): void
    {
        $cart = $this->abandonedCart($this->variantId);
        $this->useReminderConfig(['enabled' => false]);

        (new CartReminderMailer())->send((int) $cart->id, 1);

        $this->assertNull($this->email->archive);
    }
}
