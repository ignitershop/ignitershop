<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use IgniterShop\Testing\AdminFeatureTestCase;
use Tests\Support\Shop\FakeUploads;

require_once __DIR__ . '/../../_support/Shop/uploaded_files.php';

/**
 * The `lines` fields of the content forms edited as rows.
 *
 * @internal
 */
final class AdminContentRowsTest extends AdminFeatureTestCase
{
    private FakeUploads $uploads;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        $this->uploads = new FakeUploads();
    }

    protected function tearDown(): void
    {
        $this->uploads->cleanUp();
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testRowsAreSavedInTheOrderSentAndLoadedBack(): void
    {
        // A moved row keeps its index, the order of the form is what counts;
        // a row added in the browser has an `n…` index; empty rows are dropped
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'title'  => 'O nás',
            'people' => [
                'n0' => ['name' => 'Eva Demo', 'role' => 'predaj', 'phone' => '', 'photo' => ''],
                1    => ['name' => ' Peter  Demo ', 'role' => 'výroba', 'phone' => '555 0101', 'photo' => ''],
                0    => ['name' => 'Jana Demo', 'role' => '', 'phone' => '', 'photo' => '/assets/about/jana.jpg'],
                2    => ['name' => '', 'role' => '', 'phone' => '', 'photo' => ''],
            ],
            'stats' => [['value' => '2010', 'label' => 'rok začiatku']],
        ]);

        $result->assertRedirectTo(url_to('admin-about-settings'));
        Services::resetSingle('settings');
        $this->assertSame("Eva Demo | predaj |  |\nPeter Demo | výroba | 555 0101 |\nJana Demo |  |  | assets/about/jana.jpg", setting('About.people'));
        $this->assertSame('2010 | rok začiatku', setting('About.stats'));

        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/about-page')->response()->getBody();

        $this->assertStringContainsString('x-data="contentRows"', $form);
        $this->assertStringContainsString(self::input('people[0][name]', 'Eva Demo'), $form);
        $this->assertStringContainsString(self::input('people[1][phone]', '555 0101'), $form);
        $this->assertStringContainsString(self::input('people[2][photo]', 'assets/about/jana.jpg'), $form);
        // One empty row to add without JavaScript, and the template for more
        $this->assertStringContainsString(self::input('people[3][name]', ''), $form);
        $this->assertStringContainsString('name="' . esc('people[__INDEX__][name]', 'attr') . '"', $form);
        $this->assertStringNotContainsString('name="people"', $form);
    }

    public function testACellWithTheSeparatorIsRefused(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'title' => 'O nás',
            'steps' => [
                ['title' => 'Navrhneme', 'text' => 'Tvar | meno'],
            ],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Shop.rows.errors.separator', [1]));
        // The form keeps what was typed
        $this->assertStringContainsString('value="' . esc('Tvar | meno', 'attr') . '"', (string) $result->response()->getBody());
        Services::resetSingle('settings');
        $this->assertSame('', setting('About.steps'));
        $this->assertSame('', setting('About.title'));
    }

    public function testARowWithoutItsFirstCellAndAnInsecurePostLinkAreRefused(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'instagramPosts' => [['image' => 'assets/ig/1.jpg', 'url' => 'http://insecure.example/p']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Shop.rows.errors.url', [1]));

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'instagramPosts' => [['image' => '', 'url' => 'https://www.instagram.com/p/ABC/']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Shop.rows.errors.first', [1]));

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'instagramPosts' => [['image' => '../app/Config/App.php', 'url' => 'https://www.instagram.com/p/ABC/']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Shop.rows.errors.image', [1]));
        Services::resetSingle('settings');
        $this->assertSame('', setting('Home.instagramPosts'));
    }

    public function testAPhotoIsUploadedIntoARow(): void
    {
        $this->uploads->send(['uploads' => ['people' => ['n4' => ['photo' => $this->uploads->jpeg()]]]]);

        $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', [
            'title'  => 'O nás',
            'people' => ['n4' => ['name' => 'Jana Demo', 'role' => 'návrhy', 'phone' => '', 'photo' => '']],
        ])->assertRedirect();

        Services::resetSingle('settings');
        $this->assertMatchesRegularExpression('#\AJana Demo \| návrhy \|  \| ' . preg_quote($this->uploads->folder(), '#') . '[0-9a-f]{32}\.jpg\z#', (string) setting('About.people'));

        $this->uploads->send([]);
        $page = (string) $this->get('about')->response()->getBody();
        $this->assertStringContainsString(esc(base_url($this->uploads->folder()), 'attr'), $page);
    }

    public function testOldLinesWithTheWrongNumberOfCellsStayVisibleInTheForm(): void
    {
        service('settings')->set('About.stats', "2010 | rok | navyše\nbez popisu");

        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/about-page')->response()->getBody();

        $this->assertStringContainsString(self::input('stats[0][label]', 'rok | navyše'), $form);
        $this->assertStringContainsString(self::input('stats[1][value]', 'bez popisu'), $form);
    }

    private static function input(string $name, string $value): string
    {
        return 'name="' . esc($name, 'attr') . '" value="' . esc($value, 'attr') . '"';
    }
}
