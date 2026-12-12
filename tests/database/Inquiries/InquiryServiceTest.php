<?php

declare(strict_types=1);

namespace Tests\Database\Inquiries;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Cart\Entities\CartItem;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Models\CartItemModel;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Inquiries\Jobs\InquiryMailJob;
use IgniterShop\Inquiries\Libraries\InquiryMailer;
use IgniterShop\Inquiries\Libraries\InquiryPhotos;
use IgniterShop\Inquiries\Services\InquiryRequests;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Inquiries\InquiryFixtures;
use IgniterShop\Testing\Inquiries\SampleInquiryType;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * Requests, quotes, acceptance and expiry.
 *
 * @internal
 */
final class InquiryServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use InquiryFixtures;
    use OrderFixtures;
    use ReturnsFixtures;

    private MockEmail $email;
    private ImageFixtures $images;
    private InquiriesConfig $config;
    private InquiryService $service;
    private InquiryRequests $requests;

    protected function setUp(): void
    {
        parent::setUp();

        // Numbers in the form the assertions spell out, with or without a country pack
        config(InquiriesConfig::class)->numberPrefix = 'P';

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();

        $this->email = new MockEmail(config(Email::class));
        Services::injectMock('email', $this->email);

        $this->images            = new ImageFixtures();
        $this->config            = new InquiriesConfig();
        $this->config->photoPath = $this->images->root() . 'inquiries/';
        // Budgets off as in InquiryFixtures; the budget tests set them
        $this->config->anonymousPerHour = null;
        $this->config->anonymousPerDay  = null;
        $this->config->perEmailPerDay   = null;
        $this->service                  = new InquiryService($this->config, new InquiryPhotos($this->config));
        $this->requests                 = new InquiryRequests($this->config, new InquiryPhotos($this->config));
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        $this->setSellerEmail(null);
        $this->restoreEncryptionKey();
        $this->images->cleanUp();

        parent::tearDown();
    }

    public function testARequestIsNumberedAndQueuesTheMails(): void
    {
        $this->setSellerEmail('dielna@example.com');

        $inquiry = $this->submitInquiry([], $this->requests);

        $this->assertMatchesRegularExpression('/\AP' . date('Y') . '\d{6}\z/', $inquiry->number);
        $this->assertSame(InquiryStatus::New, $inquiry->status());
        $this->assertSame('jana@example.com', $inquiry->email);
        $this->assertSame(SampleInquiryType::KEY, $inquiry->type);
        $this->assertSame(['size' => '120 × 80 cm'], $inquiry->detailValues());
        $this->assertSame(2, $inquiry->quantity);
        $this->assertNull($inquiry->product_id);

        $mails = array_column($this->queuedJobs(InquiryMailer::JOB), 'mail');
        $this->assertSame([InquiryMailer::RECEIVED, InquiryMailer::SELLER], $mails);
    }

    public function testTheCustomersMailsShowTheShopNameAndTheSellersTheCompany(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');
        service('settings')->set('Seller.companyName', 'Jan Demo - DEMO');
        $this->setSellerEmail('dielna@example.com');

        try {
            $inquiry = $this->submitInquiry([], $this->requests);

            (new InquiryMailJob(['id' => $inquiry->id, 'mail' => InquiryMailer::RECEIVED]))->process();
            $customer = (string) $this->email->archive['body'];

            (new InquiryMailJob(['id' => $inquiry->id, 'mail' => InquiryMailer::SELLER]))->process();
            $seller = (string) $this->email->archive['body'];
        } finally {
            service('settings')->forget('Seller.companyName');
            service('settings')->forget('Shop.name');
        }

        $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $customer);
        $this->assertStringNotContainsString('data-mail-brand>Jan Demo', $customer);
        $this->assertStringContainsString('data-mail-brand>Jan Demo - DEMO</td>', $seller);
    }

    public function testTheSellerMailIsSkippedWithoutASellerAddress(): void
    {
        $this->submitInquiry([], $this->requests);

        $this->assertSame([InquiryMailer::RECEIVED], array_column($this->queuedJobs(InquiryMailer::JOB), 'mail'));
    }

    public function testInputIsValidated(): void
    {
        $cases = [
            'size'     => ['size' => ''],
            'quantity' => ['quantity' => '0'],
            'email'    => ['email' => 'nie-je-email'],
            'phone'    => ['phone' => '<script>'],
            'name'     => ['name' => ''],
        ];

        foreach ($cases as $field => $input) {
            try {
                $this->submitInquiry($input, $this->requests);
                $this->fail('Expected ' . $field . ' to be refused');
            } catch (InquiryException $e) {
                $this->assertArrayHasKey($field, $e->getErrors(), $field);
            }
        }

        $this->dontSeeInDatabase('inquiries', ['email' => 'jana@example.com']);
    }

    public function testAGeneralRequestNeedsADescription(): void
    {
        $this->expectException(InquiryException::class);

        $this->submitInquiry(['note' => 'krátko'], $this->requests);
    }

    public function testAProductRequestNeedsAProductTheTypeAcceptsAndOneOfItsVariants(): void
    {
        $plain        = $this->makeVariant('PLAIN-1', 1000);
        $plainProduct = (int) model(ProductVariantModel::class, false)->find($plain)?->product_id;

        try {
            $this->submitInquiry(['product_id' => (string) $plainProduct], $this->requests);
            $this->fail('A product the type does not accept was accepted');
        } catch (InquiryException $e) {
            $this->assertArrayHasKey('product_id', $e->getErrors());
        }

        $custom = $this->makeVariant('MTM-1', 5000);
        $this->makeMadeToMeasure($custom);
        $productId = (int) model(ProductVariantModel::class, false)->find($custom)?->product_id;

        $inquiry = $this->submitInquiry(['product_id' => (string) $productId, 'note' => ''], $this->requests);

        $this->assertSame($productId, $inquiry->product_id);
        $this->assertSame('Produkt MTM-1', $inquiry->product_name);
        $this->assertNull($inquiry->note);
    }

    public function testPhotosAreReEncodedAndStoredOutsideTheWebRoot(): void
    {
        $inquiry = $this->requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), [$this->images->jpeg(800, 600), $this->images->png(300, 200)], null, null, Locales::default());

        $this->assertCount(2, $inquiry->photoPaths());

        foreach ($inquiry->photoPaths() as $index => $path) {
            $this->assertMatchesRegularExpression('/\A[0-9a-f]{2}\/[0-9a-f]{32}\.jpg\z/', $path);
            $file = $this->service->photoFile($inquiry, $index);
            $this->assertIsString($file);
            $this->assertStringStartsWith($this->config->photoPath, $file);
            $this->assertSame(IMAGETYPE_JPEG, getimagesize($file)[2] ?? null);
        }

        $this->assertNull($this->service->photoFile($inquiry, 5));
    }

    public function testBadTooLargeAndTooManyPhotosAreRefusedAndNothingIsKept(): void
    {
        $cases = [
            'not an image' => [[$this->images->jpeg(100, 100, 'small.jpg'), $this->images->phpRenamedAsJpeg()], 2000 * 1024],
            'too large'    => [[$this->images->jpeg(400, 300, 'large.jpg')], 2000],
            'too many'     => [[$this->images->jpeg(10, 10, 'a.jpg'), $this->images->jpeg(10, 10, 'b.jpg'), $this->images->jpeg(10, 10, 'c.jpg'), $this->images->jpeg(10, 10, 'd.jpg')], 2000 * 1024],
        ];

        foreach ($cases as $case => [$files, $maxBytes]) {
            $this->config->photoMaxBytes = $maxBytes;
            $requests                    = new InquiryRequests($this->config, new InquiryPhotos($this->config));

            try {
                $requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), $files, null, null, Locales::default());
                $this->fail('Expected the photos to be refused: ' . $case);
            } catch (InquiryException $e) {
                $this->assertSame(['photos'], array_keys($e->getErrors()), $case);
            }
        }

        $this->dontSeeInDatabase('inquiries', ['email' => 'jana@example.com']);
        $this->assertSame([], glob($this->config->photoPath . '*/*.jpg') ?: []);
    }

    public function testThePerEmailBudgetRefusesTheNextRequestButNotOtherAddresses(): void
    {
        $this->config->perEmailPerDay = 2;
        $requests                     = new InquiryRequests($this->config, new InquiryPhotos($this->config));

        $first = $this->submitInquiry([], $requests);
        $this->submitInquiry(['email' => 'JANA@example.com'], $requests);

        try {
            $requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), [$this->images->jpeg(100, 100)], null, null, Locales::default());
            $this->fail('Expected the third request of the address to be refused');
        } catch (InquiryException $e) {
            $this->assertSame(['form' => lang('Inquiries.errors.busy')], $e->getErrors());
        }

        $this->assertSame(2, db_connect()->table('inquiries')->where('email', 'jana@example.com')->countAllResults());
        $this->assertSame([], glob($this->config->photoPath . '*/*.jpg') ?: []);
        $this->assertCount(2, $this->queuedJobs(InquiryMailer::JOB));

        // Another address is still accepted
        $this->assertSame('eva@example.com', $this->submitInquiry(['email' => 'eva@example.com'], $requests)->email);

        // A request older than a day no longer counts
        db_connect()->table('inquiries')->where('id', $first->id)->update(['submitted_at' => Time::now()->subHours(25)->toDateTimeString()]);
        $this->assertSame('jana@example.com', $this->submitInquiry([], $requests)->email);
    }

    public function testAttemptsWithPhotosThatCannotBeDecodedCountAgainstTheBudget(): void
    {
        Services::injectMock('cache', new MockCache());

        try {
            $this->config->perEmailPerDay   = 2;
            $this->config->anonymousPerHour = 3;
            $requests                       = new InquiryRequests($this->config, new InquiryPhotos($this->config));

            for ($i = 0; $i < 2; $i++) {
                try {
                    $requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), [$this->images->truncatedPng(200, 150)], null, null, Locales::default());
                    $this->fail('Expected the photo to be refused');
                } catch (InquiryException $e) {
                    $this->assertSame(['photos'], array_keys($e->getErrors()));
                    $this->assertStringContainsString(lang('Returns.errors.photoUnreadable'), $e->getErrors()['photos']);
                }
            }

            // Nothing stored, but the address has used its budget
            $this->dontSeeInDatabase('inquiries', ['email' => 'jana@example.com']);

            try {
                $this->submitInquiry([], $requests);
                $this->fail('Expected the address to be over its budget');
            } catch (InquiryException $e) {
                $this->assertSame(['form' => lang('Inquiries.errors.busy')], $e->getErrors());
            }

            // The shop-wide budget counted both attempts too: one left
            $this->assertSame('eva@example.com', $this->submitInquiry(['email' => 'eva@example.com'], $requests)->email);
            $this->expectException(InquiryException::class);
            $this->submitInquiry(['email' => 'iva@example.com'], $requests);
        } finally {
            Services::resetSingle('cache');
        }
    }

    public function testPhotosRefusedWithoutDecodingDoNotCountAgainstTheBudget(): void
    {
        Services::injectMock('cache', new MockCache());

        try {
            $this->config->perEmailPerDay   = 1;
            $this->config->anonymousPerHour = 1;
            $this->config->photoMaxBytes    = 50 * 1024;
            $requests                       = new InquiryRequests($this->config, new InquiryPhotos($this->config));

            $refused = [
                'wrong type' => [$this->images->phpRenamedAsJpeg()],
                'too large'  => [$this->images->jpegWithPhpPayload()],
                'too many'   => array_fill(0, $this->config->maxPhotos + 1, $this->images->jpeg(10, 10)),
            ];
            // Make the large one really over the limit
            file_put_contents($refused['too large'][0], str_repeat("\0", 60 * 1024), FILE_APPEND);

            foreach ($refused as $case => $files) {
                for ($i = 0; $i < 3; $i++) {
                    try {
                        $requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), $files, null, null, Locales::default());
                        $this->fail('Expected the photos to be refused: ' . $case);
                    } catch (InquiryException $e) {
                        $this->assertSame(['photos'], array_keys($e->getErrors()), $case);
                    }
                }
            }

            // The address and the shop still have their whole budget
            $this->assertSame('jana@example.com', $this->submitInquiry([], $requests)->email);
        } finally {
            Services::resetSingle('cache');
        }
    }

    public function testTheShopWideBudgetRefusesFurtherAnonymousRequests(): void
    {
        $this->config->anonymousPerHour = 2;
        $requests                       = new InquiryRequests($this->config, new InquiryPhotos($this->config));

        $first = $this->submitInquiry(['email' => 'a@example.com'], $requests);
        $this->submitInquiry(['email' => 'b@example.com'], $requests);

        try {
            $this->submitInquiry(['email' => 'c@example.com'], $requests);
            $this->fail('Expected the third anonymous request to be refused');
        } catch (InquiryException $e) {
            $this->assertSame(['form' => lang('Inquiries.errors.busy')], $e->getErrors());
        }

        $this->dontSeeInDatabase('inquiries', ['email' => 'c@example.com']);

        // A signed-in customer is not counted in the anonymous budget
        $user    = $this->makeUser();
        $inquiry = $requests->submit(SampleInquiryType::KEY, $this->inquiryInput(['email' => 'c@example.com']), [], $user->id, null, Locales::default());
        $this->assertSame($user->id, $inquiry->user_id);

        // The hour passes for the first one
        db_connect()->table('inquiries')->where('id', $first->id)->update(['submitted_at' => Time::now()->subMinutes(61)->toDateTimeString()]);
        $this->assertSame('d@example.com', $this->submitInquiry(['email' => 'd@example.com'], $requests)->email);

        // The daily budget counts the last 24 hours
        $this->config->anonymousPerHour = null;
        $this->config->anonymousPerDay  = 2;
        $requests                       = new InquiryRequests($this->config, new InquiryPhotos($this->config));

        $this->expectException(InquiryException::class);
        $this->submitInquiry(['email' => 'e@example.com'], $requests);
    }

    public function testTheBudgetSetInTheAdminWinsOverTheConfigDefault(): void
    {
        service('settings')->set('Inquiries.perEmailPerDay', 1);
        // Built as the controllers build it, from Inquiries::current()
        $requests = new InquiryRequests();

        $this->submitInquiry(['email' => 'jana@example.com'], $requests);

        try {
            $this->submitInquiry(['email' => 'jana@example.com'], $requests);
            $this->fail('Expected the second request from the address to be refused');
        } catch (InquiryException $e) {
            $this->assertSame(['form' => lang('Inquiries.errors.busy')], $e->getErrors());
        }

        // A stored null turns the limit off even where the default is on
        config(InquiriesConfig::class)->perEmailPerDay = 3;
        service('settings')->set('Inquiries.perEmailPerDay', null);
        $this->assertNull(InquiriesConfig::current()->perEmailPerDay);
        $this->assertSame('jana@example.com', $this->submitInquiry(['email' => 'jana@example.com'], new InquiryRequests())->email);
    }

    public function testPruningDeletesPhotosOfClosedAndOldRequestsOnly(): void
    {
        $photo = fn (string $name): array => [$this->images->jpeg(100, 100, $name)];

        $declinedLongAgo = $this->service->decline($this->requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), $photo('a.jpg'), null, null, Locales::default()), null);
        $declinedToday   = $this->service->decline($this->requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), $photo('b.jpg'), null, null, Locales::default()), null);
        $openOld         = $this->requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), $photo('c.jpg'), null, null, Locales::default());
        $open            = $this->requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), $photo('d.jpg'), null, null, Locales::default());

        $db = db_connect();
        $db->table('inquiries')->where('id', $declinedLongAgo->id)->update(['status_changed_at' => Time::now()->subDays(31)->toDateTimeString()]);
        $db->table('inquiries')->where('id', $openOld->id)->update(['submitted_at' => Time::now()->subDays(181)->toDateTimeString()]);

        $gone = [$this->service->photoFile($declinedLongAgo, 0), $this->service->photoFile($openOld, 0)];
        $this->assertNotContains(null, $gone);

        $this->assertSame(2, $this->service->prunePhotos());

        foreach ([$declinedLongAgo, $openOld] as $inquiry) {
            $this->assertSame([], $this->reloadInquiry($inquiry)->photoPaths());
        }

        foreach ($gone as $file) {
            $this->assertFileDoesNotExist((string) $file);
        }

        foreach ([$declinedToday, $open] as $inquiry) {
            $this->assertIsString($this->service->photoFile($this->reloadInquiry($inquiry), 0));
        }

        // Nothing left to prune; null turns a rule off
        $this->assertSame(0, $this->service->prunePhotos());
        $this->config->closedPhotoDays    = null;
        $this->config->photoRetentionDays = null;
        $this->assertSame(0, $this->service->prunePhotos(Time::now()->addYears(5)));
        $this->assertIsString($this->service->photoFile($this->reloadInquiry($open), 0));
    }

    public function testTheBudgetAndPruningDefaultsAreOn(): void
    {
        $config = new InquiriesConfig();

        $this->assertSame([30, 100, 3, 30, 180], [$config->anonymousPerHour, $config->anonymousPerDay, $config->perEmailPerDay, $config->closedPhotoDays, $config->photoRetentionDays]);
    }

    public function testAQuoteIsValidatedSentAndMailedWithASignedLink(): void
    {
        $inquiry = $this->submitInquiry([], $this->requests);

        foreach ([
            'price'           => ['price' => '12,345'],
            'valid_until'     => ['valid_until' => Time::today()->subDays(1)->toDateString()],
            'production_days' => ['production_days' => '0'],
            'tax_class_id'    => ['tax_class_id' => '999999'],
        ] as $field => $input) {
            try {
                $this->service->quote($inquiry, $this->quoteInput($input), null);
                $this->fail('Expected ' . $field . ' to be refused');
            } catch (InquiryException $e) {
                $this->assertArrayHasKey($field, $e->getErrors(), $field);
            }
        }

        $quoted = $this->service->quote($inquiry, $this->quoteInput(), null);

        $this->assertSame(InquiryStatus::Quoted, $quoted->status());
        $this->assertSame(24990, $quoted->price_gross);
        $this->assertSame(49980, $quoted->totalGross());
        $this->assertSame(1, $quoted->quote_revision);
        $this->seeInDatabase('audit_logs', ['action' => 'inquiry.status', 'subject_type' => 'inquiry', 'subject_id' => $quoted->id]);
        $this->seeInDatabase('audit_logs', ['action' => 'inquiry.quoted', 'subject_id' => $quoted->id]);

        $jobs = $this->queuedJobs(InquiryMailer::JOB);
        $this->assertSame(InquiryMailer::QUOTE, end($jobs)['mail'] ?? null);

        $job = new InquiryMailJob(['id' => $quoted->id, 'mail' => InquiryMailer::QUOTE]);
        $job->process();

        $body = html_entity_decode((string) $this->email->archive['body']);
        $this->assertStringContainsString('quotes/' . $quoted->public_id . '?expires=', $body);
        $this->assertStringContainsString('signature=', $body);
        $this->assertStringContainsString(format_money(49980), $body);
        $this->assertStringContainsString(lang('Inquiries.quote.noWithdrawal'), $body);

        $revised = $this->service->quote($quoted, $this->quoteInput(['price' => '199']), null);
        $this->assertSame(2, $revised->quote_revision);
        $this->assertSame(19900, $revised->price_gross);
    }

    public function testAcceptingPutsAFixedPricedLineIntoTheCartOnce(): void
    {
        $this->setSellerEmail('dielna@example.com');
        $quoted = $this->quotedInquiry([], $this->service);
        $carts  = new CartService();
        $cart   = $carts->create();

        $accepted = $this->service->accept($quoted, 1, $cart);

        $this->assertSame(InquiryStatus::Accepted, $accepted->status());
        $this->assertInstanceOf(Time::class, $accepted->accepted_at);
        $this->seeInDatabase('cart_items', ['cart_id' => $cart->id, 'inquiry_id' => $quoted->id, 'variant_id' => null, 'quantity' => 2]);
        $this->assertContains(InquiryMailer::ACCEPTED, array_column($this->queuedJobs(InquiryMailer::JOB), 'mail'));

        $totals = (new CartCalculator())->calculate($cart);
        $this->assertCount(1, $totals->lines);
        $this->assertSame(24990, $totals->lines[0]->unitPriceGross);
        $this->assertSame(49980, $totals->subtotalGross);
        $this->assertTrue($totals->lines[0]->isInquiry());
        $this->assertSame($quoted->number, $totals->lines[0]->sku);
        $this->assertStringContainsString('120 × 80 cm', (string) $totals->lines[0]->variantLabel);

        // A second accept of the same revision does not accept it again
        try {
            $this->service->accept($quoted, 1, $cart);
            $this->fail('A quote was accepted twice');
        } catch (InquiryException $e) {
            $this->assertArrayHasKey('quote', $e->getErrors());
        }

        // In another browser the accepted quote moves to that cart
        $other = $carts->create();
        $this->service->accept($accepted, 1, $other);
        $this->dontSeeInDatabase('cart_items', ['cart_id' => $cart->id, 'inquiry_id' => $quoted->id]);
        $this->seeInDatabase('cart_items', ['cart_id' => $other->id, 'inquiry_id' => $quoted->id]);
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'inquiry.status')->where('subject_id', $quoted->id)->like('changes', 'accepted')->countAllResults());
    }

    public function testOnlyTheRevisionTheCustomerSawCanBeAccepted(): void
    {
        $quoted  = $this->quotedInquiry([], $this->service);
        $revised = $this->service->quote($quoted, $this->quoteInput(['price' => '300']), null);

        $this->expectException(InquiryException::class);
        $this->service->accept($revised, 1, (new CartService())->create());
    }

    public function testTheQuoteButtonFollowsTheMailTheme(): void
    {
        $inquiry = $this->submitInquiry([], $this->requests);
        $quoted  = $this->service->quote($inquiry, $this->quoteInput(), null);
        $config  = config(Mail::class);
        $before  = [$config->emailAccentColor, $config->emailButtonTextColor, $config->emailFont];

        [$config->emailAccentColor, $config->emailButtonTextColor, $config->emailFont] = ['#b45309', '#fefce8', 'Verdana, sans-serif'];

        try {
            (new InquiryMailJob(['id' => $quoted->id, 'mail' => InquiryMailer::QUOTE]))->process();
        } finally {
            [$config->emailAccentColor, $config->emailButtonTextColor, $config->emailFont] = $before;
        }

        $this->assertMatchesRegularExpression('#background-color: \#b45309; color: \#fefce8; font-family: Verdana, sans-serif; font-weight: bold;[^>]*data-quote-link#', (string) $this->email->archive['body']);
    }

    public function testAnExpiredQuoteCannotBeAccepted(): void
    {
        $quoted = $this->setValidUntil($this->quotedInquiry([], $this->service), Time::yesterday()->toDateString());

        try {
            $this->service->accept($quoted, 1, (new CartService())->create());
            $this->fail('An expired quote was accepted');
        } catch (InquiryException $e) {
            $this->assertSame(['quote' => lang('Inquiries.errors.expired')], $e->getErrors());
        }
    }

    public function testTheQuantityOfAQuoteLineCannotBeChanged(): void
    {
        $quoted = $this->quotedInquiry([], $this->service);
        $carts  = new CartService();
        $cart   = $carts->create();
        $this->service->accept($quoted, 1, $cart);
        $item = model(CartItemModel::class, false)->findByInquiry((int) $cart->id, $quoted->id);
        $this->assertInstanceOf(CartItem::class, $item);

        try {
            $carts->updateItem($cart, $item->id, 10);
            $this->fail('The quantity of a quote line changed');
        } catch (CartException $e) {
            $this->assertSame(['quantity' => lang('Cart.errors.fixedQuantity')], $e->getErrors());
        }

        // Even a cart row changed behind the service's back is priced as quoted
        db_connect()->table('cart_items')->where('id', $item->id)->update(['quantity' => 50]);
        $totals = (new CartCalculator())->calculate($cart);
        $this->assertSame(2, $totals->lines[0]->quantity);
        $this->assertSame(49980, $totals->totalGross);
    }

    public function testAnOrderedQuoteBecomesAMadeToMeasureLineAndCannotBeOrderedAgain(): void
    {
        $quoted = $this->quotedInquiry([], $this->service);
        $cart   = (new CartService())->create();
        $this->service->accept($quoted, 1, $cart);
        $cart = model(CartModel::class, false)->find($cart->id);
        $this->assertNotNull($cart);

        $order = (new OrderPlacementService())->place($cart, $this->checkoutData());

        $this->seeInDatabase('order_items', [
            'order_id'           => $order->id,
            'inquiry_id'         => $quoted->id,
            'variant_id'         => null,
            'sku'                => $quoted->number,
            'unit_price_gross'   => 24990,
            'quantity'           => 2,
            'line_total_gross'   => 49980,
            'is_made_to_measure' => 1,
            'stock_deducted'     => 0,
        ]);
        $this->assertSame(49980 + $order->shipping_gross + $order->payment_fee_gross, $order->total_gross);

        $ordered = $this->reloadInquiry($quoted);
        $this->assertSame($order->id, $ordered->order_id);
        $this->assertTrue($ordered->isOrdered());

        try {
            $this->service->accept($ordered, 1, (new CartService())->create());
            $this->fail('An ordered quote was put into a cart again');
        } catch (InquiryException $e) {
            $this->assertSame(['quote' => lang('Inquiries.errors.alreadyOrdered')], $e->getErrors());
        }

        try {
            $this->service->decline($ordered, null);
            $this->fail('An ordered quote was declined');
        } catch (InquiryException $e) {
            $this->assertArrayHasKey('status', $e->getErrors());
        }
    }

    public function testAnOrderedQuoteKeepsItsProductionTimeAsTheLeadTime(): void
    {
        $quoted = $this->quotedInquiry(['production_days' => '12'], $this->service);
        $cart   = (new CartService())->create();
        $this->service->accept($quoted, 1, $cart);
        $cart = model(CartModel::class, false)->find($cart->id);
        $this->assertNotNull($cart);

        $order = (new OrderPlacementService())->place($cart, $this->checkoutData());

        $this->seeInDatabase('order_items', ['order_id' => $order->id, 'inquiry_id' => $quoted->id, 'lead_time_days' => 12]);
    }

    public function testADeclinedQuoteLineCannotBeCheckedOut(): void
    {
        $quoted = $this->quotedInquiry([], $this->service);
        $cart   = (new CartService())->create();
        $this->service->accept($quoted, 1, $cart);

        $declined = $this->service->decline($this->reloadInquiry($quoted), 'We do not make these.');

        $this->assertSame(InquiryStatus::Declined, $declined->status());
        $totals = (new CartCalculator())->calculate($cart);
        $this->assertSame([], $totals->lines);
        $this->assertTrue($totals->hasUnavailableLines());
        $this->assertSame(lang('Cart.issues.quote_unavailable'), $totals->unavailableLines[0]->issueMessage());
        $this->assertContains(InquiryMailer::DECLINED, array_column($this->queuedJobs(InquiryMailer::JOB), 'mail'));
    }

    public function testTheExpireCommandExpiresOnlyPastQuotesThatWereNotOrdered(): void
    {
        $past     = $this->setValidUntil($this->quotedInquiry([], $this->service), Time::today()->subDays(1)->toDateString());
        $today    = $this->setValidUntil($this->quotedInquiry([], $this->service), Time::today()->toDateString());
        $accepted = $this->quotedInquiry([], $this->service);
        $this->service->accept($accepted, 1, (new CartService())->create());
        $accepted = $this->setValidUntil($accepted, Time::today()->subDays(2)->toDateString());
        $new      = $this->submitInquiry([], $this->requests);

        command('inquiries:expire');

        $this->assertSame(InquiryStatus::Expired, $this->reloadInquiry($past)->status());
        $this->assertSame(InquiryStatus::Quoted, $this->reloadInquiry($today)->status());
        $this->assertSame(InquiryStatus::Expired, $this->reloadInquiry($accepted)->status());
        $this->assertSame(InquiryStatus::New, $this->reloadInquiry($new)->status());
        $this->seeInDatabase('audit_logs', ['action' => 'inquiry.status', 'subject_id' => $past->id]);

        // An expired quote can be quoted again
        $requoted = $this->service->quote($this->reloadInquiry($past), $this->quoteInput(), null);
        $this->assertSame(InquiryStatus::Quoted, $requoted->status());
    }

    public function testTheMailsRenderInTheRequestLanguage(): void
    {
        $this->setSellerEmail('dielna@example.com');
        $inquiry = $this->requests->submit(SampleInquiryType::KEY, $this->inquiryInput(), [], null, null, Locales::second());

        (new InquiryMailer())->send($inquiry->id, InquiryMailer::RECEIVED);
        $this->assertSame(lang('Inquiries.mail.received.subject', [$inquiry->number], Locales::second()), $this->email->archive['subject']);
        $this->assertSame(['jana@example.com'], (array) $this->email->archive['recipients']);

        (new InquiryMailer())->send($inquiry->id, InquiryMailer::SELLER);
        $this->assertSame(lang('Inquiries.mail.seller.subject', [$inquiry->number]), $this->email->archive['subject']);
        $this->assertStringContainsString('admin/inquiries/' . $inquiry->id, html_entity_decode((string) $this->email->archive['body']));
    }
}
