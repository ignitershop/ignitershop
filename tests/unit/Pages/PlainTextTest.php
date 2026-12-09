<?php

declare(strict_types=1);

namespace Tests\Unit\Pages;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Pages\Libraries\PlainText;
use IgniterShop\Pages\ViewModels\PageView;

/**
 * @internal
 */
final class PlainTextTest extends CIUnitTestCase
{
    public function testBlankLinesMakeParagraphsAndLineBreaksStay(): void
    {
        $this->assertSame(
            "<p>Prvý odsek<br>\ndruhý riadok</p>\n<p>Druhý odsek</p>",
            PlainText::toHtml("Prvý odsek\r\ndruhý riadok\r\n\r\n  \r\nDruhý odsek\n"),
        );
    }

    public function testMarkupIsEscaped(): void
    {
        $html = PlainText::toHtml('<script>alert(1)</script> & <b>tučné</b>');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testEmptyBodyIsEmpty(): void
    {
        $this->assertSame('', PlainText::toHtml(null));
        $this->assertSame('', PlainText::toHtml(" \n "));
    }

    public function testDescriptionFallsBackToTheBodyOnOneLine(): void
    {
        $page = new PageView(1, null, 'Kontakt', 'kontakt', "Napíšte nám.\n\nAlebo zavolajte.", '', '');

        $this->assertSame('Napíšte nám. Alebo zavolajte.', $page->description());
        $this->assertSame('Kontakt', $page->documentTitle());
        $this->assertSame('Napíšte…', $page->description(9));
    }
}
