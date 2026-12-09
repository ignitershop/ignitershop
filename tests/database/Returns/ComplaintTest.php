<?php

declare(strict_types=1);

namespace Tests\Database\Returns;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Enums\ComplaintStatus;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Jobs\ReturnsMailJob;
use IgniterShop\Returns\Libraries\ComplaintPhotos;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Services\ComplaintService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * @internal
 */
final class ComplaintTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReturnsFixtures;

    private MockEmail $email;
    private ImageFixtures $images;
    private ReturnsConfig $config;

    protected function setUp(): void
    {
        parent::setUp();

        // Numbers in the form the assertions spell out, with or without a country pack
        config(ReturnsConfig::class)->complaintNumberPrefix = 'R';

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();

        $this->email = new MockEmail(config(Email::class));
        Services::injectMock('email', $this->email);

        $this->images            = new ImageFixtures();
        $this->config            = new ReturnsConfig();
        $this->config->photoPath = $this->images->root() . 'complaints/';
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        $this->setSellerEmail(null);
        $this->restoreEncryptionKey();
        $this->images->cleanUp();

        parent::tearDown();
    }

    public function testComplaintsAreNumberedPerYearAndQueueTheMails(): void
    {
        $this->setSellerEmail('seller@example.com');
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);

        $first  = $this->service()->submit($order, $itemId, 'The leg is cracked.', 'repair', null, '203.0.113.7', Locales::default());
        $second = $this->service()->submit($order, $itemId, 'The lid does not close.', 'replacement', null, null, Locales::default());

        $year = date('Y');
        $this->assertSame('R' . $year . '000001', $first->number);
        $this->assertSame('R' . $year . '000002', $second->number);
        $this->assertSame('A-1', $first->sku);
        $this->assertSame('Produkt A-1', $first->item_name);
        $this->assertSame(ComplaintStatus::Received, $first->status());
        $this->assertSame(30, (int) round(($first->due_at->getTimestamp() - $first->submitted_at->getTimestamp()) / 86400));

        $mails = array_map(static fn (array $data): string => $data['kind'] . '/' . $data['mail'], $this->queuedJobs(ReturnsMailer::JOB));
        $this->assertSame(['complaint/received', 'complaint/seller', 'complaint/received', 'complaint/seller'], $mails);
    }

    public function testInputIsChecked(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $other   = $this->placeOrder([$this->makeVariant('B-1', 1000) => 1], ['email' => 'other@example.com']);
        $itemId  = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $foreign = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $other->id]);

        foreach ([
            [$foreign, 'The leg is cracked.', 'repair', 'order_item_id'],
            [$itemId, 'short', 'repair', 'description'],
            [$itemId, 'The leg is cracked.', 'money', 'desired_resolution'],
        ] as [$item, $description, $resolution, $field]) {
            try {
                $this->service()->submit($order, $item, $description, $resolution, null, null, Locales::default());
                $this->fail('Expected a refusal for ' . $field);
            } catch (ReturnsException $e) {
                $this->assertArrayHasKey($field, $e->getErrors());
            }
        }

        $cancelled = $this->moveOrderTo($other, Status::Cancelled);

        $this->expectException(ReturnsException::class);
        $this->service()->submit($cancelled, $foreign, 'The leg is cracked.', 'repair', null, null, Locales::default());
    }

    public function testAPhotoIsReEncodedAndStoredOutsideTheWebRoot(): void
    {
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);

        $complaint = $this->service()->submit($order, $itemId, 'The leg is cracked.', 'repair', $this->images->png(3000, 1500), null, Locales::default());

        $this->assertTrue($complaint->hasPhoto());
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{2}\/[0-9a-f]{32}\.jpg\z/', (string) $complaint->photo_path);

        $file = (new ComplaintPhotos($this->config))->file($complaint->photo_path);
        $this->assertNotNull($file);
        $this->assertStringStartsWith($this->config->photoPath, $file);

        $info = getimagesize($file);
        $this->assertNotFalse($info);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame(2000, $info[0]);
        $this->assertSame(1000, $info[1]);
    }

    public function testUploadsThatAreNotImagesOrTooLargeAreRefused(): void
    {
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);

        $this->config->photoMaxBytes = 2000;

        foreach ([
            [$this->images->phpRenamedAsJpeg(), 'photoType'],
            [$this->images->jpeg(400, 300), 'photoTooLarge'],
        ] as [$file, $error]) {
            try {
                $this->service()->submit($order, $itemId, 'The leg is cracked.', 'repair', $file, null, Locales::default());
                $this->fail('Expected the photo to be refused: ' . $error);
            } catch (ReturnsException $e) {
                $this->assertSame(['photo'], array_keys($e->getErrors()));
            }
        }

        $this->config->photoMaxBytes = 10 * 1024 * 1024;
        $this->config->photoMaxSide  = 100;

        try {
            $this->service()->submit($order, $itemId, 'The leg is cracked.', 'repair', $this->images->jpeg(400, 300), null, Locales::default());
            $this->fail('Expected the photo to be refused for its size');
        } catch (ReturnsException $e) {
            $this->assertSame(['photo' => lang('Returns.errors.photoDimensions', [100, 24])], $e->getErrors());
        }

        $this->dontSeeInDatabase('complaints', ['order_id' => $order->id]);
        $this->assertDirectoryDoesNotExist($this->config->photoPath);
    }

    public function testTheConfirmationMailHasTheHandlingDeadline(): void
    {
        $order     = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['locale' => Locales::second()]);
        $itemId    = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $complaint = $this->service()->submit($order, $itemId, 'The leg is cracked.', 'refund', null, null, Locales::second());

        (new ReturnsMailJob(['kind' => 'complaint', 'id' => $complaint->id, 'mail' => 'received']))->process();

        $this->assertSame([$order->email], $this->email->archive['recipients'] ?? null);
        $this->assertSame(lang('Returns.mail.complaint.received.subject', [$complaint->number], Locales::second()), $this->email->archive['subject'] ?? null);

        $body     = (string) ($this->email->archive['body'] ?? '');
        $deadline = (string) strstr(lang('Returns.mail.complaint.received.deadline', [], Locales::second()), '{0}', true);
        $this->assertStringContainsString($deadline . $complaint->due_at->toLocalizedString(lang('App.formats.date', [], Locales::second())), $body);
        $this->assertStringContainsString('The leg is cracked.', $body);
        $this->assertStringContainsString(lang('Returns.desiredResolution.refund', [], Locales::second()), $body);
    }

    public function testFinalStatusesNeedAResolutionAndMailTheCustomer(): void
    {
        $order     = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $itemId    = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $complaint = $this->service()->submit($order, $itemId, 'The leg is cracked.', 'repair', null, null, Locales::default());

        try {
            $this->service()->changeStatus($complaint, ComplaintStatus::Resolved);
            $this->fail('Expected a resolution to be required');
        } catch (ReturnsException $e) {
            $this->assertArrayHasKey('resolution', $e->getErrors());
        }

        $complaint = $this->service()->changeStatus($complaint, ComplaintStatus::InProgress);
        $complaint = $this->service()->changeStatus($complaint, ComplaintStatus::Resolved, 'Nohu sme vymenili.');

        $this->assertSame(ComplaintStatus::Resolved, $complaint->status());
        $this->assertInstanceOf(Time::class, $complaint->resolved_at);

        $mails = array_map(static fn (array $data): string => (string) $data['mail'], $this->queuedJobs(ReturnsMailer::JOB));
        $this->assertSame(['received', 'status', 'status'], $mails);

        (new ReturnsMailer())->send('complaint', $complaint->id, 'status');
        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Returns.mail.complaint.status.resolved'), $body);
        $this->assertStringContainsString('Nohu sme vymenili.', $body);
    }

    private function service(): ComplaintService
    {
        return new ComplaintService($this->config, new ComplaintPhotos($this->config));
    }
}
