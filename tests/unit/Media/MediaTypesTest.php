<?php

declare(strict_types=1);

namespace Tests\Unit\Media;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\FrontendPublisher;
use IgniterShop\Media\Config\Media as MediaConfig;
use IgniterShop\Media\Libraries\MediaTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Media\MediaFixtures;

/**
 * Which files are accepted, as what, and how they are shown.
 *
 * @internal
 */
final class MediaTypesTest extends CIUnitTestCase
{
    private MediaFixtures $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new MediaFixtures();
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();

        parent::tearDown();
    }

    public function testTheDetectedTypeDecidesTheExtension(): void
    {
        $types = new MediaTypes(new MediaConfig());

        $this->assertSame(['mime' => 'application/pdf', 'extension' => 'pdf'], $types->resolve('application/pdf', 'txt'));
        $this->assertSame(['mime' => 'image/jpeg', 'extension' => 'jpg'], $types->resolve('image/jpeg', 'jpeg'));
        $this->assertSame(['mime' => 'text/csv', 'extension' => 'csv'], $types->resolve('text/csv', 'txt'));
        $this->assertSame(['mime' => 'video/mp4', 'extension' => 'mp4'], $types->resolve('VIDEO/MP4', ''));
    }

    public function testScriptableTypesAreNeverAccepted(): void
    {
        $types = new MediaTypes(new MediaConfig());

        foreach (['text/html', 'image/svg+xml', 'application/xml', 'text/xml', 'application/x-php', 'application/javascript', 'application/x-msdownload'] as $mime) {
            $this->assertNull($types->resolve($mime, 'pdf'), $mime);
            $this->assertFalse(MediaTypes::isInline($mime), $mime);
        }
    }

    public function testPlainTextNamedCsvIsACsv(): void
    {
        $types = new MediaTypes(new MediaConfig());

        $this->assertSame(['mime' => 'text/csv', 'extension' => 'csv'], $types->resolve('text/plain', 'CSV'));
        $this->assertSame(['mime' => 'text/plain', 'extension' => 'txt'], $types->resolve('text/plain', 'pdf'));
    }

    public function testAZipIsAnOfficeDocumentOnlyWithItsParts(): void
    {
        $types = new MediaTypes(new MediaConfig());
        $docx  = $this->fixtures->docx();
        $plain = $this->fixtures->zip('archive.docx', ['readme.txt' => 'x']);

        $this->assertSame(
            ['mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'extension' => 'docx'],
            $types->resolve('application/zip', 'docx', $docx),
        );
        // The right parts, the wrong claim
        $this->assertNull($types->resolve('application/zip', 'xlsx', $docx));
        // A plain archive named .docx, and a plain .zip
        $this->assertNull($types->resolve('application/zip', 'docx', $plain));
        $this->assertNull($types->resolve('application/zip', 'zip', $plain));
    }

    public function testAnOleFileIsAnOldOfficeDocument(): void
    {
        $types = new MediaTypes(new MediaConfig());

        $this->assertSame(['mime' => 'application/msword', 'extension' => 'doc'], $types->resolve('application/CDFV2', 'doc', $this->fixtures->ole()));
        $this->assertSame(['mime' => 'application/vnd.ms-excel', 'extension' => 'xls'], $types->resolve('application/octet-stream', 'xls', $this->fixtures->ole('old.xls')));
        $this->assertNull($types->resolve('application/octet-stream', 'doc', $this->fixtures->text('fake.doc')));
        $this->assertNull($types->resolve('application/octet-stream', 'exe', $this->fixtures->ole('x.exe')));
    }

    public function testTheAllowListLimitsTheKnownTypes(): void
    {
        $config          = new MediaConfig();
        $config->allowed = ' PDF , txt ';
        $types           = new MediaTypes($config);

        $this->assertSame(['pdf', 'txt'], $types->extensions());
        $this->assertNotNull($types->resolve('application/pdf', 'pdf'));
        $this->assertNull($types->resolve('image/png', 'png'));
        $this->assertSame('.pdf,.txt,application/pdf,text/plain', $types->acceptAttribute());

        // An extension the domain does not know is not accepted either
        $config->allowed = 'pdf,html';
        $this->assertSame(['pdf'], (new MediaTypes($config))->extensions());
    }

    #[DataProvider('provideKind')]
    public function testKind(string $mime, string $kind): void
    {
        $this->assertSame($kind, MediaTypes::kind($mime));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideKind(): iterable
    {
        yield 'pdf' => ['application/pdf', 'pdf'];

        yield 'jpeg' => ['image/jpeg', 'image'];

        yield 'webp' => ['image/webp', 'image'];

        yield 'mp4' => ['video/mp4', 'video'];

        yield 'webm' => ['video/webm', 'video'];

        yield 'mp3' => ['audio/mpeg', 'audio'];

        yield 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'file'];

        yield 'text' => ['text/plain', 'file'];

        yield 'svg' => ['image/svg+xml', 'file'];
    }

    public function testIcons(): void
    {
        $this->assertSame('file-type-pdf', MediaTypes::icon('application/pdf'));
        $this->assertSame('file-type-docx', MediaTypes::icon('application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
        $this->assertSame('file-type-xls', MediaTypes::icon('application/vnd.ms-excel'));
        $this->assertSame('file-type-csv', MediaTypes::icon(' TEXT/CSV '));
        $this->assertSame('photo', MediaTypes::icon('image/webp'));
        $this->assertSame('movie', MediaTypes::icon('video/webm'));
        $this->assertSame('music', MediaTypes::icon('audio/mpeg'));
        $this->assertSame('file-text', MediaTypes::icon('text/markdown'));
        $this->assertSame('file', MediaTypes::icon('application/octet-stream'));
        $this->assertSame('file', MediaTypes::icon(''));
    }

    public function testEveryIconExists(): void
    {
        // The icons the package ships, so a shop without the full set has them
        $directory = FrontendPublisher::BUNDLED . '/tabler-icons/outline/';

        foreach ([...array_keys((new MediaConfig())->types), 'image/svg+xml', 'video/x-other', 'audio/x-other', 'text/x-other', 'application/x-other'] as $mime) {
            $this->assertFileExists($directory . MediaTypes::icon($mime) . '.svg', $mime);
        }
    }

    public function testTheIconHelperFallsBackToAPlainFile(): void
    {
        helper('media');

        $this->assertSame(icon('file-type-pdf', 'x'), media_icon('application/pdf', 'x'));
        $this->assertSame(icon('file'), media_icon('application/x-unknown'));
        $this->assertStringStartsWith('<svg class="icon"', media_icon('video/mp4'));
    }

    public function testSizesForPeople(): void
    {
        $this->assertSame("820\u{a0}B", MediaTypes::formatSize(820, 'en'));
        $this->assertSame("14\u{a0}kB", MediaTypes::formatSize(14_200, 'en'));
        $this->assertSame("1.2\u{a0}MB", MediaTypes::formatSize(1_234_567, 'en'));
        $this->assertSame("1,2\u{a0}MB", MediaTypes::formatSize(1_234_567, 'sk'));
        $this->assertSame("25\u{a0}MB", MediaTypes::formatSize(25_000_000, 'sk'));
        $this->assertSame("0\u{a0}B", MediaTypes::formatSize(-5, 'en'));
    }
}
