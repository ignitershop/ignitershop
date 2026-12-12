<?php

declare(strict_types=1);

namespace Tests\Database\Reviews;

use CodeIgniter\Config\Factories;
use CodeIgniter\Database\Query;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Reviews\Config\ReviewPhotos;
use IgniterShop\Reviews\Config\Reviews;
use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Enums\ReviewStatus;
use IgniterShop\Reviews\Exceptions\ReviewException;
use IgniterShop\Reviews\Services\ReviewService;
use IgniterShop\Reviews\Services\ReviewStats;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Reviews\ReviewFixtures;

/**
 * @internal
 */
final class ReviewServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReviewFixtures;

    public function testAReviewOfASentOrderWaitsForApproval(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();
        $lines   = $service->reviewable($order);

        $this->assertCount(2, $lines);

        $review = $service->submit($order, (int) $lines[0]['item']->id, $this->input(), '203.0.113.7');

        $this->assertSame(ReviewStatus::Pending, $review->status());
        $this->assertTrue($review->isVerifiedPurchase());
        $this->assertSame($lines[0]['productId'], $review->product_id);
        $this->assertSame('Jana N.', $review->author_name);
        // Not counted until approved
        $this->assertFalse((new ReviewStats())->summary($review->product_id)->hasReviews());
        $this->assertInstanceOf(Review::class, $service->reviewable($order)[0]['review']);
    }

    public function testAutoApprovePublishesAtOnce(): void
    {
        $order               = $this->orderOfTwo();
        $config              = Reviews::current();
        $config->autoApprove = true;
        $service             = new ReviewService($config);
        $line                = $service->reviewable($order)[0];

        $review = $service->submit($order, (int) $line['item']->id, $this->input(['rating' => '4']));

        $this->assertTrue($review->isApproved());
        $summary = (new ReviewStats())->summary($review->product_id);
        $this->assertSame(1, $summary->count);
        $this->assertSame(4, $summary->sum);
    }

    public function testOnlyASentOrderCanBeReviewed(): void
    {
        $order   = $this->orderOfTwo(Status::Processing);
        $service = new ReviewService();

        $this->expectException(ReviewException::class);
        $service->submit($order, (int) $service->reviewable($order)[0]['item']->id, $this->input());
    }

    public function testOneReviewPerProductOfTheOrder(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();
        $itemId  = (int) $service->reviewable($order)[0]['item']->id;
        $service->submit($order, $itemId, $this->input());

        try {
            $service->submit($order, $itemId, $this->input());
            $this->fail('A second review of the same line was stored.');
        } catch (ReviewException $e) {
            $this->assertSame(['item' => lang('Reviews.errors.duplicate')], $e->getErrors());
        }
    }

    public function testALineOfAnotherOrderIsRefused(): void
    {
        $order   = $this->orderOfTwo();
        $other   = $this->orderOfTwo();
        $service = new ReviewService();

        $this->expectException(ReviewException::class);
        $service->submit($order, (int) $service->reviewable($other)[0]['item']->id, $this->input());
    }

    public function testValidatesTheInput(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();

        try {
            $service->submit($order, (int) $service->reviewable($order)[0]['item']->id, ['rating' => '7', 'body' => 'krátko', 'name' => '']);
            $this->fail('Invalid input was accepted.');
        } catch (ReviewException $e) {
            $this->assertSame(['rating', 'body', 'name'], array_keys($e->getErrors()));
        }
    }

    public function testModerationRecountsTheStars(): void
    {
        $order    = $this->orderOfTwo();
        $service  = new ReviewService();
        $lines    = $service->reviewable($order);
        $review   = $service->submit($order, (int) $lines[0]['item']->id, $this->input(['rating' => '5']));
        $stats    = new ReviewStats();
        $events   = [];
        $listener = static function (mixed $changed = null, string $action = '') use (&$events): void {
            $events[] = $action;
        };
        Events::on('review.changed', $listener);

        try {
            $review = $service->approve($review);
            $this->assertSame(5, $stats->summary($review->product_id)->sum);

            $review = $service->reply($review, '  Ďakujeme!  ');
            $this->assertSame('Ďakujeme!', $review->reply);
            $this->assertInstanceOf(Time::class, $review->replied_at);

            $review = $service->reject($review);
            $this->assertFalse($stats->summary($review->product_id)->hasReviews());

            $service->delete($review);
            $this->dontSeeInDatabase('reviews', ['id' => $review->id]);
        } finally {
            Events::removeListener('review.changed', $listener);
        }

        $this->assertSame(['approved', 'replied', 'rejected', 'deleted'], $events);
    }

    public function testPhotosAreStoredWithTheReviewAndGoWithIt(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $order   = $this->orderOfTwo();
            $service = new ReviewService();
            $line    = $service->reviewable($order)[0];

            $review = $service->submit($order, (int) $line['item']->id, $this->input(), null, [$fixtures->jpeg(1600, 1200, 'a.jpg'), $fixtures->png(800, 600, 'b.png')]);

            $this->seeNumRecords(2, 'review_photos', ['review_id' => $review->id]);
            $this->seeInDatabase('review_photos', ['review_id' => $review->id, 'position' => 0, 'width' => 1600, 'height' => 1200]);
            $this->assertNotSame([], $fixtures->storedFiles());

            $service->delete($review);

            $this->seeNumRecords(0, 'review_photos', ['review_id' => $review->id]);
            $this->assertSame([], $fixtures->storedFiles());
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testOnlyAnApprovedReviewsPhotosArePublic(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $order   = $this->orderOfTwo();
            $service = new ReviewService();
            $line    = $service->reviewable($order)[0];

            $review = $service->submit($order, (int) $line['item']->id, $this->input(), null, [$fixtures->jpeg(1600, 1200, 'a.jpg')]);
            $hidden = $this->filesIn($fixtures, 'originals');
            $this->assertSame([], $this->filesIn($fixtures, 'public'), 'A pending review has public photo files');

            $review = $service->approve($review);
            $public = $this->filesIn($fixtures, 'public');
            $this->assertNotSame([], $public);
            $this->assertCount(1, $this->filesIn($fixtures, 'originals'));

            $review = $service->reject($review);
            $this->assertSame([], $this->filesIn($fixtures, 'public'), 'A rejected review has public photo files');
            $this->assertSame($hidden, $this->filesIn($fixtures, 'originals'));
            $this->assertInstanceOf(Time::class, $review->rejected_at);

            $review = $service->approve($review);
            $this->assertSame($public, $this->filesIn($fixtures, 'public'));
            $this->assertNull($review->rejected_at);
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testAPendingReviewsPhotosAreNeverWrittenToThePublicFolder(): void
    {
        $fixtures = $this->photoStorage();
        $seen     = [];
        // While the review is stored, after the photos are processed
        $listener = function (Query $query) use ($fixtures, &$seen): void {
            if (str_contains($query->getQuery(), 'review_photos') && str_starts_with(ltrim($query->getQuery()), 'INSERT')) {
                $seen[] = $this->filesIn($fixtures, 'public');
            }
        };
        Events::on('DBQuery', $listener);

        try {
            $order   = $this->orderOfTwo();
            $service = new ReviewService();
            $line    = $service->reviewable($order)[0];

            $review = $service->submit($order, (int) $line['item']->id, $this->input(), null, [$fixtures->jpeg(1600, 1200, 'a.jpg')]);

            $this->assertSame([[]], $seen);
            $this->assertSame([], $this->filesIn($fixtures, 'public'));
            $this->assertGreaterThan(1, count($this->filesIn($fixtures, 'originals')), 'The original and its renditions');

            $service->approve($review);
            $this->assertNotSame([], $this->filesIn($fixtures, 'public'));
        } finally {
            Events::removeListener('DBQuery', $listener);
            $fixtures->cleanUp();
        }
    }

    public function testPhotosOfReviewsRejectedLongAgoArePruned(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $service = new ReviewService();
            $old     = $this->rejectedReviewWithPhoto($service, $fixtures, '-31 days');
            $recent  = $this->rejectedReviewWithPhoto($service, $fixtures, '-29 days');

            config(ReviewPhotos::class)->rejectedPhotoDays = 0;
            $this->assertSame(0, $service->prunePhotos());
            $this->seeNumRecords(1, 'review_photos', ['review_id' => $old->id]);

            config(ReviewPhotos::class)->rejectedPhotoDays = 30;
            $files                                         = $this->filesIn($fixtures, 'originals');
            $this->assertSame(1, $service->prunePhotos());

            $this->seeNumRecords(0, 'review_photos', ['review_id' => $old->id]);
            $this->seeNumRecords(1, 'review_photos', ['review_id' => $recent->id]);
            // The review itself stays
            $this->seeInDatabase('reviews', ['id' => $old->id, 'status' => 'rejected']);
            $left = $this->filesIn($fixtures, 'originals');
            $this->assertNotSame([], $left);
            $this->assertLessThan(count($files), count($left));
            $this->assertSame([], $this->filesIn($fixtures, 'public'));

            // The recent one can still be published with its photos
            $service->approve($recent);
            $this->assertNotSame([], $this->filesIn($fixtures, 'public'));
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testPruningTakesPhotosOfUnapprovedReviewsOutOfThePublicFolder(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $order               = $this->orderOfTwo();
            $config              = Reviews::current();
            $config->autoApprove = true;
            $service             = new ReviewService($config);
            $review              = $service->submit($order, (int) $service->reviewable($order)[0]['item']->id, $this->input(), null, [$fixtures->jpeg(800, 600, 'a.jpg')]);
            $this->assertNotSame([], $this->filesIn($fixtures, 'public'));

            // Stored before photos were hidden: pending, files still public
            $this->db->table('reviews')->where('id', $review->id)->update(['status' => 'pending']);

            command('reviews:prune-photos');

            $this->assertSame([], $this->filesIn($fixtures, 'public'));
            $this->seeNumRecords(1, 'review_photos', ['review_id' => $review->id]);
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testErasingTheCustomerAnonymisesTheirReviewsAndDeletesThePhotos(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $order   = $this->orderOfTwo();
            $other   = $this->orderOfTwo();
            $service = new ReviewService();
            $lines   = $service->reviewable($order);

            $review = $service->approve($service->submit($order, (int) $lines[0]['item']->id, $this->input(), '203.0.113.7', [$fixtures->jpeg(1600, 1200, 'a.jpg')]));
            $kept   = $service->submit($other, (int) $service->reviewable($other)[0]['item']->id, $this->input(), '203.0.113.8');
            $this->assertNotSame([], $fixtures->storedFiles());

            (new CustomerService())->anonymise((int) $order->customer_id);

            $erased = $service->find((int) $review->id);
            $this->assertSame(lang('Reviews.erasedAuthor', [], $review->locale), $erased->author_name);
            $this->assertNull($erased->ip_address);
            // The rating and the text stay published
            $this->assertTrue($erased->isApproved());
            $this->assertSame($review->body, $erased->body);
            $this->seeNumRecords(0, 'review_photos', ['review_id' => $review->id]);
            $this->assertSame([], $fixtures->storedFiles());

            // Other customers' reviews are untouched
            $this->assertSame('Jana N.', $service->find((int) $kept->id)->author_name);
            $this->assertSame('203.0.113.8', $service->find((int) $kept->id)->ip_address);
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testTooManyPhotosAreRefusedBeforeAnythingIsStored(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $order             = $this->orderOfTwo();
            $config            = Reviews::current();
            $config->maxPhotos = 1;
            $service           = new ReviewService($config);
            $line              = $service->reviewable($order)[0];

            try {
                $service->submit($order, (int) $line['item']->id, $this->input(), null, [$fixtures->jpeg(400, 300, 'a.jpg'), $fixtures->jpeg(400, 300, 'b.jpg')]);
                $this->fail('Two photos over a limit of one were accepted');
            } catch (ReviewException $e) {
                $this->assertArrayHasKey('photos', $e->getErrors());
            }

            $this->seeNumRecords(0, 'reviews', []);
            $this->assertSame([], $fixtures->storedFiles());
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testAFakePhotoStopsTheReviewAndLeavesNoFiles(): void
    {
        $fixtures = $this->photoStorage();

        try {
            $order   = $this->orderOfTwo();
            $service = new ReviewService();
            $line    = $service->reviewable($order)[0];

            try {
                $service->submit($order, (int) $line['item']->id, $this->input(), null, [$fixtures->jpeg(400, 300), $fixtures->phpRenamedAsJpeg()]);
                $this->fail('A PHP file passed as a photo');
            } catch (ReviewException $e) {
                $this->assertArrayHasKey('photos', $e->getErrors());
            }

            $this->seeNumRecords(0, 'reviews', []);
            $this->assertSame([], $fixtures->storedFiles());
        } finally {
            $fixtures->cleanUp();
        }
    }

    private function rejectedReviewWithPhoto(ReviewService $service, ImageFixtures $fixtures, string $rejected): Review
    {
        $order  = $this->orderOfTwo();
        $review = $service->submit($order, (int) $service->reviewable($order)[0]['item']->id, $this->input(), null, [$fixtures->jpeg(800, 600, 'r' . $order->id . '.jpg')]);
        $review = $service->reject($service->approve($review));
        $this->db->table('reviews')->where('id', $review->id)->update(['rejected_at' => Time::now()->modify($rejected)->toDateTimeString()]);

        return $review;
    }

    /**
     * Stored files under one folder of the fixtures (originals or public).
     *
     * @phpstan-impure
     *
     * @return list<string>
     */
    private function filesIn(ImageFixtures $fixtures, string $folder): array
    {
        $files = array_values(array_filter($fixtures->storedFiles(), static fn (string $file): bool => str_starts_with($file, $folder . '/')));
        sort($files);

        return $files;
    }

    /**
     * Review photos written under a throwaway folder.
     */
    private function photoStorage(): ImageFixtures
    {
        $fixtures              = new ImageFixtures();
        $config                = new ReviewPhotos();
        $config->originalsPath = $fixtures->root() . 'originals/';
        $config->publicPath    = $fixtures->root() . 'public/';
        Factories::injectMock('config', ReviewPhotos::class, $config);

        return $fixtures;
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function input(array $overrides = []): array
    {
        return [...['rating' => '5', 'title' => 'Krásna práca', 'body' => 'Poctivo spracované, odporúčam.', 'name' => 'Jana N.'], ...$overrides];
    }
}
