<?php

declare(strict_types=1);

namespace Tests\Unit\Media;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Media\Libraries\FileName;
use IgniterShop\Media\Libraries\FileServer;

/**
 * File names in URLs and headers, and byte ranges.
 *
 * @internal
 */
final class FileNameTest extends CIUnitTestCase
{
    public function testSlugKeepsTheExtension(): void
    {
        $this->assertSame('navod-na-pouzitie.pdf', FileName::slug('Návod na použitie.PDF'));
        $this->assertSame('technicky-list-2026.xlsx', FileName::slug('Technický list (2026).xlsx'));
        $this->assertSame('readme', FileName::slug('README'));
        $this->assertSame('lsct.pdf', FileName::slug('ľščť?!.pdf'));
        $this->assertSame('file.pdf', FileName::slug('…….pdf'));
        $this->assertSame(100 + 4, strlen(FileName::slug(str_repeat('a', 300) . '.pdf')));
    }

    public function testCleanDropsPathsAndControlCharacters(): void
    {
        $this->assertSame('passwd', FileName::clean('../../etc/passwd'));
        $this->assertSame('a.pdf', FileName::clean('C:\\Users\\jano\\a.pdf'));
        $this->assertSame('invoicefdp.exe', FileName::clean("invoice\u{202E}fdp.exe"));
        $this->assertSame('a b.pdf', FileName::clean("  a\t\nb.pdf  "));
        $this->assertSame('file', FileName::clean('...'));
        $this->assertSame('file', FileName::clean("\xff\xfe.pdf"));
        $this->assertSame('Návod.pdf', FileName::clean('Návod.pdf'));

        $long = FileName::clean(str_repeat('ž', 200) . '.pdf');
        $this->assertLessThanOrEqual(255, strlen($long));
        $this->assertStringEndsWith('.pdf', $long);
        $this->assertTrue(mb_check_encoding($long, 'UTF-8'));
    }

    public function testContentDispositionFollowsRfc5987(): void
    {
        $this->assertSame(
            "inline; filename=\"Navod na pouzitie.pdf\"; filename*=UTF-8''N%C3%A1vod%20na%20pou%C5%BEitie.pdf",
            FileName::contentDisposition('Návod na použitie.pdf', true),
        );
        $this->assertSame(
            "attachment; filename=\"a_b.txt\"; filename*=UTF-8''a%22b.txt",
            FileName::contentDisposition('a"b.txt', false),
        );
        // No header injection
        $this->assertStringNotContainsString("\n", FileName::contentDisposition("a\r\nSet-Cookie: x=1.pdf", true));
    }

    public function testRanges(): void
    {
        $this->assertNull(FileServer::parseRange('', 100));
        $this->assertSame([0, 9], FileServer::parseRange('bytes=0-9', 100));
        $this->assertSame([90, 99], FileServer::parseRange('bytes=90-', 100));
        $this->assertSame([80, 99], FileServer::parseRange('bytes=-20', 100));
        $this->assertSame([0, 99], FileServer::parseRange('bytes=-200', 100));
        $this->assertSame([50, 99], FileServer::parseRange('bytes=50-500', 100));
        $this->assertFalse(FileServer::parseRange('bytes=100-', 100));
        $this->assertFalse(FileServer::parseRange('bytes=20-10', 100));
        $this->assertFalse(FileServer::parseRange('bytes=-0', 100));
        // Several ranges, other units and nonsense: the whole file
        $this->assertNull(FileServer::parseRange('bytes=0-1,5-6', 100));
        $this->assertNull(FileServer::parseRange('items=0-1', 100));
        $this->assertNull(FileServer::parseRange('bytes=-', 100));
        $this->assertNull(FileServer::parseRange('bytes=a-b', 100));
    }
}
