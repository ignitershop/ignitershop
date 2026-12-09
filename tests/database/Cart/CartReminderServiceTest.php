<?php

declare(strict_types=1);

namespace Tests\Database\Cart;

use CodeIgniter\Config\Factories;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Cart\Data\ReminderCandidate;
use IgniterShop\Cart\Libraries\CartReminderMailer;
use IgniterShop\Cart\Services\CartReminderService;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Cart\Services\ReminderOptouts;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Cart\ReminderFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * @internal
 */
final class CartReminderServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReminderFixtures;
    use ReturnsFixtures;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useReminderConfig();
        $this->variantId = $this->makeVariant('REM-1', 2490);
    }

    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testADueCartWithConsentIsPicked(): void
    {
        $cart = $this->abandonedCart($this->variantId);

        $candidates = (new CartReminderService())->candidates();

        $this->assertCount(1, $candidates);
        $this->assertSame($cart->id, $candidates[0]->cart->id);
        $this->assertSame('jana@example.com', $candidates[0]->email);
        $this->assertSame(1, $candidates[0]->number);
        $this->assertCount(1, $candidates[0]->totals->lines);
    }

    public function testCartsOutsideTheTimeWindowAreSkipped(): void
    {
        $this->abandonedCart($this->variantId, 'recent@example.com', hoursAgo: 1);
        $this->abandonedCart($this->variantId, 'old@example.com', hoursAgo: 80);

        $this->assertSame([], $this->emails());
    }

    public function testCartsWithoutAnAddressOrItemsAreSkipped(): void
    {
        $this->abandonedCart($this->variantId, null);

        $empty = (new CartService())->create();
        (new CartService())->setReminderContact($empty, 'empty@example.com', true, Locales::default());
        $this->ageCart($empty, 5);

        $this->assertSame([], $this->emails());
    }

    public function testCartsWithOnlyUnavailableLinesAreSkipped(): void
    {
        $this->abandonedCart($this->variantId);

        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $this->variantId]);
        db_connect()->table('products')->where('id', $productId)->update(['status' => 'draft']);

        $this->assertSame([], $this->emails());
    }

    public function testOrderedCartsAreSkipped(): void
    {
        $cart = $this->abandonedCart($this->variantId);
        db_connect()->table('carts')->where('id', $cart->id)->update(['order_id' => $this->insertOrderRow('someone@example.com')]);

        $this->assertSame([], $this->emails());
    }

    public function testAnOrderFromTheSameAddressSinceTheCartWasCreatedSkipsIt(): void
    {
        $this->abandonedCart($this->variantId);
        $this->insertOrderRow('jana@example.com');

        $this->assertSame([], $this->emails());
    }

    public function testWithoutConsentNothingIsSentWhileConsentIsRequired(): void
    {
        // The address is not even kept without consent (checkout/contact),
        // but a cart with one must still be refused.
        $cart = $this->abandonedCart($this->variantId, consent: false);
        db_connect()->table('carts')->where('id', $cart->id)->update(['email' => 'jana@example.com']);

        $this->assertSame([], $this->emails());

        $this->useReminderConfig(['requireMarketingConsent' => false]);

        $this->assertSame(['jana@example.com'], $this->emails());
    }

    public function testTheConsentOfTheCustomerCountsForTheirAccountCart(): void
    {
        $users = model(UserModel::class, false);
        $users->save(new User(['email' => 'account@example.com', 'password' => 'Trieda-Lipa-4821', 'active' => 1]));
        $user = $users->findById($users->getInsertID());
        $this->assertInstanceOf(User::class, $user);
        $now = Time::now()->toDateTimeString();
        db_connect()->table('customers')->insert([
            'user_id'    => $user->id,
            'email'      => 'account@example.com',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // No e-mail and no consent on the cart: the user's address is used
        $this->abandonedCart($this->variantId, null, false, userId: (int) $user->id);

        $this->assertSame([], $this->emails());

        db_connect()->table('customers')->where('user_id', $user->id)->update(['marketing_consent_at' => $now]);

        $this->assertSame(['account@example.com'], $this->emails());
    }

    public function testErasingTheCustomerForgetsTheirCarts(): void
    {
        $customers = new CustomerService();
        $customer  = $customers->findOrCreateForEmail('Jana@Example.com');
        $cart      = $this->abandonedCart($this->variantId);
        $other     = $this->abandonedCart($this->variantId, 'other@example.com');
        db_connect()->table('carts')->where('id', $cart->id)->update(['billing_address' => json_encode(['name' => 'Jana N.'])]);

        $this->assertSame(['jana@example.com', 'other@example.com'], $this->emails());

        $customers->anonymise((int) $customer->id);

        $this->assertSame(['other@example.com'], $this->emails());
        $fresh = $this->freshCart((int) $cart->id);
        $this->assertNull($fresh->email);
        $this->assertNull($fresh->marketing_consent_at);
        $this->assertNull($fresh->billing_address);
        $this->assertSame('other@example.com', $this->freshCart((int) $other->id)->email);
    }

    public function testTheCartConsentDoesNotCountForAnErasedCustomer(): void
    {
        $customers = new CustomerService();
        $customer  = $customers->anonymise((int) $customers->findOrCreateForEmail('erased@example.com')->id);
        $cart      = $this->abandonedCart($this->variantId);
        db_connect()->table('carts')->where('id', $cart->id)->update(['customer_id' => $customer->id]);

        $this->assertSame([], $this->emails());
        $this->assertNull((new CartReminderService())->candidate((int) $cart->id));
    }

    public function testUnsubscribedAddressesAreSkipped(): void
    {
        $this->abandonedCart($this->variantId, 'jana@example.com');

        (new ReminderOptouts())->optOut(ReminderOptouts::hash(' Jana@Example.com '));

        $this->assertSame([], $this->emails());
        $this->dontSeeInDatabase('cart_reminder_optouts', ['email_hash' => 'jana@example.com']);
    }

    public function testRunMarksTheCartQueuesOneMailAndLeavesTheLastChangeAlone(): void
    {
        $cart = $this->abandonedCart($this->variantId);

        $queued = (new CartReminderService())->run();

        $this->assertCount(1, $queued);
        $fresh = $this->freshCart((int) $cart->id);
        $this->assertSame(1, $fresh->reminder_count);
        $this->assertInstanceOf(Time::class, $fresh->reminder_sent_at);
        $this->assertSame((string) $cart->updated_at, (string) $fresh->updated_at);
        $this->assertSame([['cart_id' => $cart->id, 'number' => 1]], $this->queuedJobs(CartReminderMailer::JOB));

        // One reminder per cart
        $this->assertSame([], (new CartReminderService())->run());
        $this->assertCount(1, $this->queuedJobs(CartReminderMailer::JOB));
    }

    public function testADryRunMarksAndQueuesNothing(): void
    {
        $cart = $this->abandonedCart($this->variantId);

        $this->assertCount(1, (new CartReminderService())->run(true));
        $this->assertSame(0, $this->freshCart((int) $cart->id)->reminder_count);
        $this->assertSame([], $this->queuedJobs(CartReminderMailer::JOB));
    }

    public function testASecondReminderOnlyWhenConfiguredAndDue(): void
    {
        $cart = $this->abandonedCart($this->variantId, hoursAgo: 30);
        (new CartReminderService())->run();

        // Off by default
        db_connect()->table('carts')->where('id', $cart->id)->update(['reminder_sent_at' => Time::now()->subHours(25)->toDateTimeString()]);
        $this->assertSame([], $this->emails());

        $this->useReminderConfig(['secondReminderAfterHours' => 24]);
        $candidates = (new CartReminderService())->candidates();
        $this->assertCount(1, $candidates);
        $this->assertSame(2, $candidates[0]->number);

        (new CartReminderService())->run();
        $this->assertSame(2, $this->freshCart((int) $cart->id)->reminder_count);
        $this->assertSame([], $this->emails());
    }

    public function testStatsCountRemindedAndOrderedCarts(): void
    {
        $reminded = $this->abandonedCart($this->variantId, 'a@example.com');
        $this->abandonedCart($this->variantId, 'b@example.com');
        (new CartReminderService())->run();

        db_connect()->table('carts')->where('id', $reminded->id)->update(['order_id' => $this->insertOrderRow('a@example.com')]);

        $this->assertSame(['sent' => 2, 'recovered' => 1], (new CartReminderService())->stats());
    }

    /**
     * @return list<string> addresses of the carts due for a reminder
     */
    private function emails(): array
    {
        return array_map(static fn (ReminderCandidate $candidate): string => $candidate->email, (new CartReminderService())->candidates());
    }
}
