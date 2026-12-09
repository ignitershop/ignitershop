<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Config\Seo;
use IgniterShop\Catalog\Data\MetaSubject;
use IgniterShop\Catalog\Libraries\DefaultMetaSuggester;

/**
 * @internal
 */
final class DefaultMetaSuggesterTest extends CIUnitTestCase
{
    public function testTheTitleIsTheNameAndTheSiteWhenItFits(): void
    {
        $suggestion = $this->suggester('Demo Shop')->suggest(new MetaSubject(MetaSubject::CATEGORY, 'Hats', '', 'en'));

        $this->assertSame('Hats | Demo Shop', $suggestion->title);
    }

    public function testATitleTooLongForTheSiteIsTheNameAlone(): void
    {
        $name       = 'Hand-knitted merino wool winter hats with a pompom';
        $suggestion = $this->suggester('A Rather Long Demo Shop Name')->suggest(new MetaSubject(MetaSubject::CATEGORY, $name, '', 'en'));

        $this->assertSame($name, $suggestion->title);
    }

    public function testAVeryLongNameIsCutAtAWord(): void
    {
        $name  = str_repeat('Merino ', 15);
        $title = $this->suggester('Demo Shop')->suggest(new MetaSubject(MetaSubject::PRODUCT, $name, '', 'en'))->title;

        $this->assertLessThanOrEqual(60, mb_strlen($title));
        $this->assertStringEndsWith('Merino…', $title);
    }

    public function testTheDescriptionIsThePlainTextCutToFit(): void
    {
        $text        = '<p>Warm   hats</p> <p>' . str_repeat('knitted by hand, ', 20) . '</p>';
        $description = $this->suggester('Demo Shop')->suggest(new MetaSubject(MetaSubject::CATEGORY, 'Hats', $text, 'en'))->description;

        $this->assertStringStartsWith('Warm hats knitted by hand,', $description);
        $this->assertLessThanOrEqual(160, mb_strlen($description));
        $this->assertStringEndsWith('…', $description);
        $this->assertStringNotContainsString('<', $description);
    }

    public function testWithoutTextTheDescriptionIsASentenceForTheKind(): void
    {
        $suggester = $this->suggester('Demo Shop');

        $this->assertSame(
            lang('Catalog.seo.categoryDescription', ['Hats', 'Demo Shop'], 'en'),
            $suggester->suggest(new MetaSubject(MetaSubject::CATEGORY, 'Hats', ' ', 'en'))->description,
        );
        $this->assertSame(
            lang('Catalog.seo.productDescription', ['Beanie', 'Demo Shop'], 'sk'),
            $suggester->suggest(new MetaSubject(MetaSubject::PRODUCT, 'Beanie', '', 'sk'))->description,
        );
    }

    public function testWithoutASiteNameNothingIsAddedForIt(): void
    {
        $config           = new Seo();
        $config->siteName = '';
        $suggester        = new class ($config) extends DefaultMetaSuggester {
            protected function siteName(): string
            {
                return '';
            }
        };

        $suggestion = $suggester->suggest(new MetaSubject(MetaSubject::CATEGORY, 'Hats', '', 'en'));

        $this->assertSame('Hats', $suggestion->title);
        $this->assertSame(lang('Catalog.seo.categoryDescriptionNoSite', ['Hats'], 'en'), $suggestion->description);
    }

    public function testTheConfigPicksTheImplementation(): void
    {
        $this->assertInstanceOf(DefaultMetaSuggester::class, (new Seo())->makeSuggester());
    }

    private function suggester(string $site): DefaultMetaSuggester
    {
        $config           = new Seo();
        $config->siteName = $site;

        return new DefaultMetaSuggester($config);
    }
}
