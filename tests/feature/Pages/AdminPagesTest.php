<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Users\Models\UserModel;

/**
 * @internal
 */
final class AdminPagesTest extends AdminFeatureTestCase
{
    private PageService $pages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pages = new PageService();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/pages');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/pages');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testStaffWithoutPagesPermissionIsDenied(): void
    {
        /** @var User $user */
        $user = fake(UserModel::class);
        $user->addPermission('admin.access');

        $this->actingAs($user)->get('admin')->assertOK();

        $result = $this->actingAs($user)->get('admin/pages');
        $result->assertRedirect();
        $this->dontSeeInDatabase('pages', []);
        $this->postAs($user, 'admin/pages', ['translations' => [Locales::default() => ['title' => 'Nie']]])->assertRedirect();
        $this->dontSeeInDatabase('page_translations', ['title' => 'Nie']);
    }

    public function testAdminAndSuperadminCanManagePages(): void
    {
        $this->assertTrue($this->admin()->can('pages.manage'));
        $this->assertTrue($this->userInGroup('superadmin')->can('pages.manage'));
        $this->assertFalse($this->userInGroup('customer')->can('pages.manage'));
    }

    public function testAdminSeesTheList(): void
    {
        $this->pages->create(['code' => 'terms', 'is_published' => true], [Locales::default() => ['title' => 'Obchodné podmienky', 'body' => 'Text']]);
        $this->pages->create([], [Locales::default() => ['title' => 'Koncept stránky']]);

        $result = $this->actingAs($this->admin())->get('admin/pages');

        $result->assertOK();
        $result->assertSeeLink('Obchodné podmienky');
        $result->assertSeeLink('Koncept stránky');
        $result->assertSee(lang('Pages.admin.isDraft'));
    }

    public function testAdminCreatesADraft(): void
    {
        $result = $this->postAs($this->admin(), 'admin/pages', [
            'code'           => 'shipping',
            'position'       => '3',
            'show_in_footer' => '1',
            'translations'   => [
                Locales::default() => ['title' => 'Doprava a platba', 'slug' => '', 'body' => 'Doručujeme kuriérom.'],
                Locales::second()  => ['title' => '', 'slug' => '', 'body' => ''],
            ],
        ]);

        $pageId = (int) $this->grabFromDatabase('pages', 'id', ['code' => 'shipping']);
        $result->assertRedirectTo(url_to('admin-page-edit', $pageId));
        $this->seeInDatabase('pages', ['id' => $pageId, 'position' => 3, 'show_in_footer' => 1, 'is_published' => 0]);
        $this->seeInDatabase('page_translations', ['page_id' => $pageId, 'locale' => Locales::default(), 'slug' => 'doprava-a-platba', 'body' => 'Doručujeme kuriérom.']);
        $this->dontSeeInDatabase('page_translations', ['page_id' => $pageId, 'locale' => Locales::second()]);
        $this->dontSeeInDatabase('page_versions', ['page_id' => $pageId]);
    }

    public function testInvalidPageReRendersTheForm(): void
    {
        $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Podmienky']]);

        $result = $this->postAs($this->admin(), 'admin/pages', [
            'code'         => 'terms',
            'position'     => 'first',
            'translations' => [
                Locales::default() => ['title' => ''],
                Locales::second()  => ['title' => '', 'body' => 'Body without a title'],
            ],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Pages.admin.formHasErrors'));
        $result->assertSee(lang('Pages.validation.codeTaken'));
        $this->seeNumRecords(1, 'pages', []);
    }

    public function testTakenSlugReRendersTheForm(): void
    {
        $this->pages->create([], [Locales::default() => ['title' => 'Kontakt']]);

        $result = $this->postAs($this->admin(), 'admin/pages', [
            'translations' => [Locales::default() => ['title' => 'Kontakty', 'slug' => 'kontakt']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Pages.validation.slugTaken', ['kontakt']));
    }

    public function testEditingAPublishedBodyRecordsAVersion(): void
    {
        $pageId = $this->pages->create(['code' => 'terms', 'is_published' => true], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 1']]);

        $this->actingAs($this->admin())->get('admin/pages/' . $pageId)->assertSee(lang('Pages.admin.versionNumber', [1]));

        $form = ['position' => '0', 'show_in_footer' => '0', 'translations' => [Locales::default() => ['title' => 'Podmienky', 'slug' => '', 'body' => 'Znenie 1']]];
        $this->postAs($this->admin(), 'admin/pages/' . $pageId, $form)->assertSessionHas('message', lang('Pages.admin.updated'));

        $form['translations'][Locales::default()]['body'] = 'Znenie 2';
        $result                                           = $this->postAs($this->admin(), 'admin/pages/' . $pageId, $form);

        $result->assertRedirectTo(url_to('admin-page-edit', $pageId));
        $result->assertSessionHas('message', lang('Pages.admin.updatedWithVersion', [2]));
        $this->assertSame(2, $this->pages->currentVersion('terms'));

        $version = $this->actingAs($this->admin())->get('admin/pages/' . $pageId . '/versions/1');
        $version->assertOK();
        $version->assertSee('Znenie 1');
        $version->assertDontSee('Znenie 2');
    }

    public function testCodeCannotBeChangedOnEdit(): void
    {
        $pageId = $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Podmienky']]);

        $this->postAs($this->admin(), 'admin/pages/' . $pageId, [
            'code'         => 'hacked',
            'translations' => [Locales::default() => ['title' => 'Podmienky']],
        ])->assertRedirect();

        $this->seeInDatabase('pages', ['id' => $pageId, 'code' => 'terms']);
    }

    public function testPublishAndUnpublish(): void
    {
        $pageId = $this->pages->create([], [Locales::default() => ['title' => 'Kontakt', 'body' => 'Napíšte nám']]);

        $this->postAs($this->admin(), 'admin/pages/' . $pageId . '/publish')->assertRedirectTo(url_to('admin-page-edit', $pageId));
        $this->seeInDatabase('pages', ['id' => $pageId, 'is_published' => 1]);
        $this->seeInDatabase('page_versions', ['page_id' => $pageId, 'version' => 1]);

        // Unpublishing asks first, with the action as the button label
        $edit = $this->actingAs($this->admin())->get('admin/pages/' . $pageId);
        $this->assertStringContainsString('hx-confirm="' . esc(lang('Pages.admin.unpublishConfirm'), 'attr') . '" data-confirm-label="' . esc(lang('Pages.admin.unpublish'), 'attr') . '"', (string) $edit->response()->getBody());

        $this->postAs($this->admin(), 'admin/pages/' . $pageId . '/unpublish');
        $this->seeInDatabase('pages', ['id' => $pageId, 'is_published' => 0]);
    }

    public function testSaveAndPublishSavesTheTextFirst(): void
    {
        $result = $this->postAs($this->admin(), 'admin/pages/save-publish', [
            'translations' => [Locales::default() => ['title' => 'Kontakt', 'body' => 'Napíšte nám']],
        ]);

        $pageId = (int) $this->grabFromDatabase('page_translations', 'page_id', ['slug' => 'kontakt']);
        $result->assertRedirectTo(url_to('admin-page-edit', $pageId));
        $result->assertSessionHas('message', lang('Pages.admin.published'));
        $this->seeInDatabase('pages', ['id' => $pageId, 'is_published' => 1]);
        $this->seeInDatabase('page_versions', ['page_id' => $pageId, 'version' => 1]);

        $draft = $this->pages->create([], [Locales::default() => ['title' => 'Akcia', 'body' => 'Starý text']]);

        $this->postAs($this->admin(), 'admin/pages/' . $draft . '/save-publish', [
            'translations' => [Locales::default() => ['title' => 'Akcia', 'body' => 'Nový text']],
        ])->assertRedirectTo(url_to('admin-page-edit', $draft));
        $this->seeInDatabase('pages', ['id' => $draft, 'is_published' => 1]);
        $this->seeInDatabase('page_versions', ['page_id' => $draft, 'version' => 1, 'body' => 'Nový text']);
    }

    public function testInvalidSaveAndPublishLeavesTheDraft(): void
    {
        $draft = $this->pages->create([], [Locales::default() => ['title' => 'Akcia']]);

        $this->postAs($this->admin(), 'admin/pages/' . $draft . '/save-publish', [
            'translations' => [Locales::default() => ['title' => '']],
        ])->assertSee(lang('Pages.admin.formHasErrors'));
        $this->seeInDatabase('pages', ['id' => $draft, 'is_published' => 0]);
    }

    public function testTheFormOffersSaveAndPublishOnlyForADraft(): void
    {
        $draft     = $this->pages->create([], [Locales::default() => ['title' => 'Akcia']]);
        $published = $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'Kontakt']]);

        $this->actingAs($this->admin())->get('admin/pages/' . $draft)->assertSee('formaction="' . url_to('admin-page-update-publish', $draft) . '"');
        $this->actingAs($this->admin())->get('admin/pages/' . $published)->assertDontSee(lang('Pages.admin.saveAndPublish'));
    }

    public function testDeletesOnlyPagesWithoutACode(): void
    {
        $terms = $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Podmienky']]);
        $other = $this->pages->create([], [Locales::default() => ['title' => 'Akcia']]);

        $this->postAs($this->admin(), 'admin/pages/' . $other . '/delete')->assertRedirectTo(url_to('admin-pages'));
        $this->dontSeeInDatabase('pages', ['id' => $other]);

        $this->postAs($this->admin(), 'admin/pages/' . $terms . '/delete')->assertSessionHas('error', lang('Pages.validation.hasCode'));
        $this->seeInDatabase('pages', ['id' => $terms]);
    }

    public function testUnknownPageIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->admin())->get('admin/pages/999999');
    }
}
