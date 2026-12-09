<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\MarkdownText;

/**
 * @internal
 */
final class MarkdownTextTest extends CIUnitTestCase
{
    private MarkdownText $text;

    protected function setUp(): void
    {
        parent::setUp();

        $this->text = new MarkdownText();
    }

    public function testFormatsTheBasics(): void
    {
        $html = $this->text->toHtml("Ručne **šité**, *bavlna*.\n\n- jeden\n- dva\n\n1. prvý\n2. druhý");

        $this->assertStringContainsString('<strong>šité</strong>', $html);
        $this->assertStringContainsString('<em>bavlna</em>', $html);
        $this->assertStringContainsString("<ul>\n<li>jeden</li>", $html);
        $this->assertStringContainsString("<ol>\n<li>prvý</li>", $html);
    }

    public function testKeepsSingleLineBreaksOfPlainDescriptions(): void
    {
        $this->assertSame("<p>Bavlna.<br>\nRučne šité.</p>", $this->text->toHtml("Bavlna.\nRučne šité."));
    }

    public function testEscapesRawHtml(): void
    {
        $html = $this->text->toHtml("<script>alert(1)</script>\n\nText <img src=x onerror=alert(1)> a <b>tučné</b>");

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testDropsUnsafeLinks(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'vbscript:x', 'data:text/html;base64,PHNjcmlwdD4=', 'file:///etc/passwd'] as $url) {
            $html = $this->text->toHtml('[klik](' . $url . ')');

            $this->assertStringNotContainsString('href="' . $url, $html, $url);
            $this->assertStringNotContainsStringIgnoringCase('javascript:', $html, $url);
        }
    }

    public function testExternalLinksAreNofollow(): void
    {
        $html = $this->text->toHtml('[Návod](https://example.org/navod)');

        $this->assertStringContainsString('href="https://example.org/navod"', $html);
        $this->assertMatchesRegularExpression('/rel="[^"]*\\bnofollow\\b[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/rel="[^"]*\\bnoopener\\b[^"]*"/', $html);
    }

    public function testImagesBecomeTheirAltText(): void
    {
        $html = $this->text->toHtml('Pozri ![ceramic <b>vase</b>](https://tracker.example.org/p.gif)');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('tracker.example.org', $html);
        $this->assertStringContainsString('ceramic', $html);
    }

    public function testHeadingsMoveBelowThePageHeadings(): void
    {
        $html = $this->text->toHtml("# Rozmery\n\n## Detail\n\n###### Drobné");

        $this->assertStringContainsString('<h3>Rozmery</h3>', $html);
        $this->assertStringContainsString('<h4>Detail</h4>', $html);
        $this->assertStringContainsString('<h6>Drobné</h6>', $html);
    }

    public function testEmptyTextIsEmpty(): void
    {
        $this->assertSame('', $this->text->toHtml("  \n "));
        $this->assertSame('', $this->text->toText(''));
    }

    public function testPlainTextHasNoFormatting(): void
    {
        $plain = $this->text->toText("# Rozmery\n\n**Šírka** 40 cm & *výška* 60 cm.\n\n- cotton\n- linen\n\n<b>nie</b> [viac](https://example.org)");

        $this->assertSame('Rozmery Šírka 40 cm & výška 60 cm. cotton linen nie viac', $plain);
    }
}
