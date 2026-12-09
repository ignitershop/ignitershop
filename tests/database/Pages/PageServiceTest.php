<?php

declare(strict_types=1);

namespace Tests\Database\Pages;

use CodeIgniter\Config\Factories;
use Config\App;
use IgniterShop\Pages\Database\Seeds\LegalPagesSeeder;
use IgniterShop\Pages\Exceptions\PageValidationException;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\ViewModels\PageLink;
use IgniterShop\Pages\ViewModels\PageVersion;
use IgniterShop\Pages\ViewModels\PageView;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class PageServiceTest extends DatabaseTestCase
{
    private PageService $pages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pages = new PageService();
    }

    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testSlugsAreGeneratedAndUniquePerLocale(): void
    {
        $first = $this->pages->create([], [
            Locales::default() => ['title' => 'Doprava a platba'],
            Locales::second()  => ['title' => 'Shipping'],
        ]);
        // Same title again: the Slovak slug gets a suffix.
        $second = $this->pages->create([], [Locales::default() => ['title' => 'Doprava a platba']]);
        // A slug may repeat across locales.
        $third = $this->pages->create([], [Locales::default() => ['title' => 'Shipping']]);

        $this->seeInDatabase('page_translations', ['page_id' => $first, 'locale' => Locales::default(), 'slug' => 'doprava-a-platba']);
        $this->seeInDatabase('page_translations', ['page_id' => $first, 'locale' => Locales::second(), 'slug' => 'shipping']);
        $this->seeInDatabase('page_translations', ['page_id' => $second, 'locale' => Locales::default(), 'slug' => 'doprava-a-platba-2']);
        $this->seeInDatabase('page_translations', ['page_id' => $third, 'locale' => Locales::default(), 'slug' => 'shipping']);
    }

    public function testAnExplicitSlugMustBeFreeInItsLocale(): void
    {
        $this->pages->create([], [Locales::default() => ['title' => 'Kontakt', 'slug' => 'kontakt']]);

        try {
            $this->pages->create([], [Locales::default() => ['title' => 'Iný kontakt', 'slug' => 'Kontakt']]);
            $this->fail('A taken slug was accepted.');
        } catch (PageValidationException $e) {
            $this->assertArrayHasKey('translations.' . Locales::default() . '.slug', $e->getErrors());
        }
    }

    public function testEditingKeepsTheSlugUnlessANewOneIsGiven(): void
    {
        $pageId = $this->pages->create([], [Locales::default() => ['title' => 'O nás']]);

        $this->pages->update($pageId, [], [Locales::default() => ['title' => 'O našej dielni', 'slug' => '']]);
        $this->seeInDatabase('page_translations', ['page_id' => $pageId, 'slug' => 'o-nas', 'title' => 'O našej dielni']);

        $this->pages->update($pageId, [], [Locales::default() => ['title' => 'O našej dielni', 'slug' => 'dielna']]);
        $this->seeInDatabase('page_translations', ['page_id' => $pageId, 'slug' => 'dielna']);
    }

    public function testCreateNeedsTheDefaultLocale(): void
    {
        $this->expectException(PageValidationException::class);

        $this->pages->create([], [Locales::second() => ['title' => 'Only English']]);
    }

    public function testADraftHasNoVersion(): void
    {
        $pageId = $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 1']]);

        $this->assertNull($this->pages->update($pageId, [], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 2']]));
        $this->seeNumRecords(0, 'page_versions', ['page_id' => $pageId]);
        $this->assertNull($this->pages->currentVersion('terms'));
    }

    public function testPublishingRecordsTheFirstVersionInEveryLocale(): void
    {
        $pageId = $this->pages->create(['code' => 'terms'], [
            Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 1'],
            Locales::second()  => ['title' => 'Terms', 'body' => 'Text 1'],
        ]);

        $this->assertSame(1, $this->pages->setPublished($pageId, true));
        $this->seeInDatabase('page_versions', ['page_id' => $pageId, 'version' => 1, 'locale' => Locales::default(), 'body' => 'Znenie 1']);
        $this->seeInDatabase('page_versions', ['page_id' => $pageId, 'version' => 1, 'locale' => Locales::second(), 'body' => 'Text 1']);
        $this->assertSame(1, $this->pages->currentVersion('terms'));
    }

    public function testAVersionIsWrittenOnlyWhenAPublishedBodyChanges(): void
    {
        $pageId = $this->pages->create(['code' => 'terms', 'is_published' => true], [
            Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 1'],
        ]);
        $this->assertSame(1, $this->pages->currentVersion('terms'));

        // Title, slug, meta and settings changes are not new terms.
        $this->assertNull($this->pages->update($pageId, ['position' => 5, 'show_in_footer' => true], [
            Locales::default() => ['title' => 'Obchodné podmienky', 'slug' => 'podmienky', 'body' => "Znenie 1\r\n", 'meta_title' => 'VOP'],
        ]));
        $this->assertSame(1, $this->pages->currentVersion('terms'));

        // A changed body is.
        $this->assertSame(2, $this->pages->update($pageId, [], [Locales::default() => ['title' => 'Obchodné podmienky', 'body' => 'Znenie 2']]));

        // So is a body in a locale the last version did not have.
        $this->assertSame(3, $this->pages->update($pageId, [], [Locales::second() => ['title' => 'Terms', 'body' => 'Text 2']]));

        $this->seeNumRecords(1, 'page_versions', ['page_id' => $pageId, 'version' => 2]);
        $this->seeNumRecords(2, 'page_versions', ['page_id' => $pageId, 'version' => 3]);
        $this->assertSame(3, $this->pages->currentVersion('terms'));
    }

    public function testRepublishingRecordsAVersionOnlyForAChangedBody(): void
    {
        $pageId = $this->pages->create(['code' => 'terms', 'is_published' => true], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 1']]);

        $this->pages->setPublished($pageId, false);
        $this->assertNull($this->pages->currentVersion('terms'), 'An unpublished page has no current version.');

        $this->assertNull($this->pages->setPublished($pageId, true));
        $this->assertSame(1, $this->pages->currentVersion('terms'));

        $this->pages->setPublished($pageId, false);
        $this->pages->update($pageId, [], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 2']]);
        $this->assertSame(2, $this->pages->setPublished($pageId, true));
    }

    public function testCurrentVersionOfAnUnknownCodeIsNull(): void
    {
        $this->assertNull($this->pages->currentVersion('unknown'));
    }

    public function testVersionReturnsThePublishedTextWithADefaultLocaleFallback(): void
    {
        $pageId = $this->pages->create(['code' => 'terms', 'is_published' => true], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 1']]);
        $this->pages->update($pageId, [], [Locales::default() => ['title' => 'Podmienky', 'body' => 'Znenie 2']]);

        $first = $this->pages->version('terms', 1, Locales::second());

        $this->assertInstanceOf(PageVersion::class, $first);
        $this->assertSame(Locales::default(), $first->locale);
        $this->assertSame('Znenie 1', $first->body);
        $this->assertSame('Znenie 2', $this->pages->version('terms', 2, Locales::default())?->body);
        $this->assertNull($this->pages->version('terms', 3, Locales::default()));
        $this->assertCount(2, $this->pages->versions($pageId));
    }

    public function testPublishedBySlugResolvesTheLocaleAndSkipsDrafts(): void
    {
        $this->pages->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava', 'body' => 'Po Slovensku'],
            Locales::second()  => ['title' => 'Shipping', 'body' => 'In English'],
        ]);
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'Len slovensky', 'body' => 'Text']]);
        $this->pages->create([], [Locales::default() => ['title' => 'Koncept']]);

        $this->assertSame('Po Slovensku', $this->pages->publishedBySlug('doprava', Locales::default())?->body);
        $this->assertSame('In English', $this->pages->publishedBySlug('shipping', Locales::second())?->body);
        // The Slovak slug in English points to the English slug.
        $this->assertSame('shipping', $this->pages->publishedBySlug('doprava', Locales::second())?->slug);
        // Without an English translation the Slovak page is shown.
        $this->assertSame('len-slovensky', $this->pages->publishedBySlug('len-slovensky', Locales::second())?->slug);
        // An English slug does not resolve in Slovak.
        $this->assertNotInstanceOf(PageView::class, $this->pages->publishedBySlug('shipping', Locales::default()));
        $this->assertNotInstanceOf(PageView::class, $this->pages->publishedBySlug('koncept', Locales::default()));
    }

    public function testFooterLinksArePublishedFooterPagesInOrder(): void
    {
        $this->pages->create(['is_published' => true, 'show_in_footer' => true, 'position' => 2], [
            Locales::default() => ['title' => 'Kontakt'],
            Locales::second()  => ['title' => 'Contact'],
        ]);
        $this->pages->create(['is_published' => true, 'show_in_footer' => true, 'position' => 1], [Locales::default() => ['title' => 'Podmienky']]);
        $this->pages->create(['is_published' => true, 'position' => 0], [Locales::default() => ['title' => 'Mimo pätičky']]);
        $this->pages->create(['show_in_footer' => true], [Locales::default() => ['title' => 'Koncept']]);

        $titles = static fn (array $links): array => array_map(static fn (PageLink $link): string => $link->title, $links);

        $this->assertSame(['Podmienky', 'Kontakt'], $titles($this->pages->footerLinks(Locales::default())));
        $this->assertSame(['Podmienky', 'Contact'], $titles($this->pages->footerLinks(Locales::second())));
    }

    public function testAPageWithACodeCannotBeDeleted(): void
    {
        $terms = $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Podmienky']]);
        $other = $this->pages->create([], [Locales::default() => ['title' => 'Akcia']]);

        $this->pages->delete($other);
        $this->dontSeeInDatabase('pages', ['id' => $other]);

        $this->expectException(PageValidationException::class);
        $this->pages->delete($terms);
    }

    public function testCodeIsUnique(): void
    {
        $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Podmienky']]);

        $this->expectException(PageValidationException::class);
        $this->pages->create(['code' => 'terms'], [Locales::default() => ['title' => 'Druhé podmienky']]);
    }

    public function testLegalPagesSeederIsIdempotentAndPublishesOutsideProduction(): void
    {
        $this->seed(LegalPagesSeeder::class);
        $this->pages->update(
            (int) $this->grabFromDatabase('pages', 'id', ['code' => 'terms']),
            [],
            [Locales::default() => ['title' => 'Obchodné podmienky', 'body' => 'Upravené znenie']],
        );
        $this->seed(LegalPagesSeeder::class);

        $this->seeNumRecords(5, 'pages', []);
        $this->seeNumRecords(10, 'page_translations', []);

        foreach (LegalPagesSeeder::CODES as $code) {
            $this->seeInDatabase('pages', ['code' => $code, 'is_published' => 1, 'show_in_footer' => 1]);
        }

        // The admin's edit survived the second run.
        $this->seeInDatabase('page_translations', ['locale' => Locales::default(), 'body' => 'Upravené znenie']);
        $this->assertSame(2, $this->pages->currentVersion('terms'));

        // The platform's placeholders are English in every language; a
        // country pack brings texts in its own
        foreach ([Locales::default(), Locales::second()] as $locale) {
            $this->assertStringContainsString('Model withdrawal form', (string) $this->pages->publishedByCode('withdrawal', $locale)?->body);
        }
    }

    public function testLegalPagePlaceholdersNameNoCountry(): void
    {
        $this->seed(LegalPagesSeeder::class);

        foreach (LegalPagesSeeder::CODES as $code) {
            foreach ([Locales::default(), Locales::second()] as $locale) {
                $body = (string) $this->pages->publishedByCode($code, $locale)?->body;

                $this->assertNotSame('', $body);
                $this->assertDoesNotMatchRegularExpression('/Slovak|Slovensk|\bSR\b|\beur/iu', $body);
            }
        }
    }

    /**
     * @param list<string> $supported
     */
    #[DataProvider('provideLegalPagesSeederWritesEveryLanguageOfTheShop')]
    public function testLegalPagesSeederWritesEveryLanguageOfTheShop(string $default, array $supported): void
    {
        $app                   = clone config(App::class);
        $app->defaultLocale    = $default;
        $app->supportedLocales = $supported;
        Factories::injectMock('config', App::class, $app);

        $this->seed(LegalPagesSeeder::class);
        $this->seed(LegalPagesSeeder::class);

        $pages = new PageService();

        $this->seeNumRecords(count(LegalPagesSeeder::CODES), 'pages', []);
        $this->seeNumRecords(count(LegalPagesSeeder::CODES) * count($supported), 'page_translations', []);

        foreach ($supported as $locale) {
            $this->seeNumRecords(count(LegalPagesSeeder::CODES), 'page_translations', ['locale' => $locale]);
        }

        // A language without its own placeholders gets the English ones
        $this->assertStringContainsString('Model withdrawal form', (string) $pages->publishedByCode('withdrawal', 'de')?->body);
        $this->assertStringContainsString('Model withdrawal form', (string) $pages->publishedByCode('withdrawal', 'en')?->body);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideLegalPagesSeederWritesEveryLanguageOfTheShop(): iterable
    {
        yield 'English shop' => ['en', ['en', 'sk', 'de']];

        yield 'Slovak shop' => ['sk', ['sk', 'en', 'de']];

        yield 'shop without Slovak' => ['de', ['de', 'en']];
    }
}
