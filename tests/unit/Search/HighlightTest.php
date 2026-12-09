<?php

declare(strict_types=1);

namespace Tests\Unit\Search;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Search\Libraries\Highlight;

/**
 * @internal
 */
final class HighlightTest extends CIUnitTestCase
{
    public function testMarksMatchesAndEscapesEverythingElse(): void
    {
        $formatted = '<script>alert(1)</script> ' . Highlight::PRE . 'Trič<b>ko' . Highlight::POST . ' & "more"';

        $html = Highlight::toHtml($formatted);

        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt; <mark>Trič&lt;b&gt;ko</mark> &amp; &quot;more&quot;', $html);
    }

    public function testRawHtmlTagsFromTheIndexNeverSurvive(): void
    {
        $html = Highlight::toHtml('<mark onclick="x">fake</mark> <img src=x onerror=alert(1)>');

        $this->assertStringNotContainsString('<mark', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function testUnpairedMarkersAreBalanced(): void
    {
        $this->assertSame('a <mark>b</mark>', Highlight::toHtml('a ' . Highlight::PRE . 'b'));
        $this->assertSame('a b', Highlight::toHtml('a ' . Highlight::POST . 'b'));
        $this->assertSame('<mark>a</mark> b', Highlight::toHtml(Highlight::PRE . Highlight::PRE . 'a' . Highlight::POST . ' b' . Highlight::POST));
    }

    public function testStripRemovesMarkersBeforeIndexing(): void
    {
        $this->assertSame('ab', Highlight::strip(Highlight::PRE . 'a' . Highlight::POST . 'b'));
        $this->assertSame('ab', Highlight::plain(Highlight::PRE . 'a' . Highlight::POST . 'b'));
    }
}
