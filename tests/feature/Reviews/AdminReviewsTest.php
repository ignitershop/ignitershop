<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Reviews\Config\ReviewPhotos;
use IgniterShop\Reviews\Config\Reviews;
use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Services\ReviewService;
use IgniterShop\Reviews\Services\ReviewStats;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Reviews\ReviewFixtures;

/**
 * @internal
 */
final class AdminReviewsTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReviewFixtures;

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/reviews');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testStaffWithoutThePermissionAreDenied(): void
    {
        $review = $this->review('Nikto ma nevidí.');
        $user   = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->actingAs($user)->get('admin/reviews')->assertRedirect();
        $this->actingAs($user)->get('admin/reviews/photos/' . $review->id . '/1')->assertRedirect();
        $this->postAs($user, 'admin/reviews/' . $review->id . '/approve')->assertRedirect();
        $this->seeInDatabase('reviews', ['id' => $review->id, 'status' => 'pending']);

        // Moderation alone does not open the settings
        $user->addPermission('reviews.manage');
        $this->actingAs($user)->get('admin/reviews')->assertOK();
        $this->actingAs($user)->get('admin/reviews/settings')->assertRedirect();
    }

    public function testEveryAdminRouteOfTheModuleNeedsAPermission(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();

        $checked = 0;

        foreach (['GET', 'POST'] as $verb) {
            foreach (array_keys($routes->getRoutes($verb)) as $route) {
                if (! str_starts_with((string) $route, 'admin/reviews')) {
                    continue;
                }

                $filters = $routes->getFiltersForRoute((string) $route, $verb);
                $this->assertNotSame([], array_filter($filters, static fn (string $filter): bool => str_starts_with($filter, 'permission:')), $verb . ' ' . $route);
                $checked++;
            }
        }

        $this->assertGreaterThan(3, $checked);
    }

    public function testPendingReviewsAreListedFirst(): void
    {
        $this->review('Čaká na mňa.');

        $result = $this->actingAs($this->admin())->get('admin/reviews');

        $result->assertOK();
        $result->assertSee('Čaká na mňa.');
        $result->assertSee(lang('Reviews.admin.approve'));
        $result->assertSee(lang('Reviews.admin.pendingNotice', [1]));
    }

    public function testApprovingOverHtmxPublishesAndReturnsTheRow(): void
    {
        $review = $this->review('Lovely vase.');

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/reviews/' . $review->id . '/approve');

        $result->assertOK();
        $result->assertSee('data-review-row');
        $result->assertSee(lang('Reviews.admin.approved'));
        $this->seeInDatabase('reviews', ['id' => $review->id, 'status' => 'approved']);
        $this->assertSame(1, (new ReviewStats())->summary($review->product_id)->count);
    }

    public function testRepliesAndDeletes(): void
    {
        $review = $this->review('Fajn.');

        $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/reviews/' . $review->id . '/reply', ['reply' => 'Vďaka!'])->assertOK();
        $this->seeInDatabase('reviews', ['id' => $review->id, 'reply' => 'Vďaka!']);

        $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/reviews/' . $review->id . '/delete')->assertOK();
        $this->dontSeeInDatabase('reviews', ['id' => $review->id]);
    }

    public function testStaffSeeThePhotosOfAPendingReviewThatAreNotPublic(): void
    {
        $fixtures              = new ImageFixtures();
        $config                = new ReviewPhotos();
        $config->originalsPath = $fixtures->root() . 'originals/';
        $config->publicPath    = $fixtures->root() . 'public/';
        Factories::injectMock('config', ReviewPhotos::class, $config);

        try {
            $order   = $this->orderOfTwo();
            $service = new ReviewService();
            $review  = $service->submit($order, (int) $service->reviewable($order)[0]['item']->id, ['rating' => '5', 'body' => 'S fotkou. Odporúčam.', 'name' => 'Jana N.'], null, [$fixtures->jpeg(800, 600)]);
            $photoId = (int) $this->db->table('review_photos')->where('review_id', $review->id)->get()->getRow()->id;
            $url     = 'admin/reviews/photos/' . $photoId . '/320';

            $this->assertSame([], array_filter($fixtures->storedFiles(), static fn (string $file): bool => str_starts_with($file, 'public/')));

            $this->actingAs($this->admin())->get('admin/reviews')->assertSee(site_url($url));

            $result = $this->actingAs($this->admin())->get($url);
            $result->assertOK();
            $this->assertSame('image/jpeg', $result->response()->getHeaderLine('Content-Type'));
            $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($result->response()->getBody() ?? '')[2] ?? null);

            $this->actingAs($this->userInGroup('customer'))->get($url)->assertRedirect();

            try {
                $this->actingAs($this->admin())->get('admin/reviews/photos/' . $photoId . '/999');
                $this->fail('A width without a rendition was served');
            } catch (PageNotFoundException) {
            }
        } finally {
            $fixtures->cleanUp();
        }
    }

    public function testSettingsAreForSuperadmins(): void
    {
        $this->actingAs($this->admin())->get('admin/reviews/settings')->assertRedirect();

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/reviews/settings', [
            'autoApprove' => '1', 'requestsEnabled' => '1', 'requestDelayDays' => '10', 'requestMaxAgeDays' => '45',
        ]);

        $result->assertRedirectTo(url_to('admin-review-settings'));
        $config = Reviews::current();
        $this->assertTrue($config->autoApprove);
        $this->assertTrue($config->requestsEnabled);
        // Not posted: an unticked box
        $this->assertFalse($config->requireMarketingConsent);
        $this->assertSame(10, $config->requestDelayDays);
        $this->assertSame(45, $config->requestMaxAgeDays);
    }

    public function testTheOldestOrderMustBeOlderThanTheDelay(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/reviews/settings', ['requestDelayDays' => '30', 'requestMaxAgeDays' => '20']);

        $result->assertOK();
        $result->assertSee(lang('Reviews.admin.maxAgeTooShort'));
    }

    private function review(string $body): Review
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();

        return $service->submit($order, (int) $service->reviewable($order)[0]['item']->id, ['rating' => '5', 'body' => $body . ' Odporúčam.', 'name' => 'Jana N.']);
    }
}
