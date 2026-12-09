<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Media\Config\Media as MediaConfig;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Libraries\FileResponse;
use IgniterShop\Media\Libraries\FileServer;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Media\MediaFixtures;

/**
 * Who gets a stored file, and with which headers.
 *
 * @internal
 */
final class MediaServingTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private MediaFixtures $fixtures;
    private MediaService $service;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new MediaFixtures();
        $config         = $this->fixtures->config();
        Factories::injectMock('config', MediaConfig::class, $config);
        $this->service = new MediaService($config);

        $this->productId = $this->product('active');
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();
        Factories::reset('config');

        parent::tearDown();
    }

    public function testAPublicPdfIsShownInlineAndMayBeFramedByTheShop(): void
    {
        $media  = $this->upload($this->fixtures->pdf('Návod na použitie.pdf'));
        $result = $this->get($this->path($media->publicUrl()));

        $result->assertStatus(200);
        $response = $result->response();
        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        $this->assertSame("inline; filename=\"Navod na pouzitie.pdf\"; filename*=UTF-8''N%C3%A1vod%20na%20pou%C5%BEitie.pdf", $response->getHeaderLine('Content-Disposition'));
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame(FileServer::PDF_POLICY, $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'self'", $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringNotContainsString('sandbox', $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringNotContainsString('script-src', $response->getHeaderLine('Content-Security-Policy'));
        $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        $this->assertSame('public, max-age=3600', $response->getHeaderLine('Cache-Control'));
        $this->assertSame((string) $media->size, $response->getHeaderLine('Content-Length'));
        $this->assertSame((string) file_get_contents($this->fixtures->root() . 'in/Návod na použitie.pdf'), $this->body($result));
    }

    public function testOtherFilesAreSandboxedAndNeverFramed(): void
    {
        $media  = $this->upload($this->fixtures->text());
        $result = $this->get($this->path($media->publicUrl()));

        $response = $result->response();
        $this->assertSame('text/plain; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame(FileServer::POLICY, $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringStartsWith("sandbox; default-src 'none'", $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->getHeaderLine('Content-Security-Policy'));
        $this->assertStringStartsWith('inline;', $response->getHeaderLine('Content-Disposition'));
    }

    public function testDownloadAndOfficeFilesAreAttachments(): void
    {
        $pdf  = $this->upload($this->fixtures->pdf());
        $docx = $this->upload($this->fixtures->docx('Technický list.docx'));

        $download = $this->get($this->path($pdf->publicUrl(true)))->response();
        $this->assertStringStartsWith('attachment; filename="manual.pdf"', $download->getHeaderLine('Content-Disposition'));
        $this->assertSame('application/pdf', $download->getHeaderLine('Content-Type'));

        $office = $this->get($this->path($docx->publicUrl()))->response();
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $office->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith('attachment; filename="Technicky list.docx"', $office->getHeaderLine('Content-Disposition'));
        $this->assertSame(FileServer::POLICY, $office->getHeaderLine('Content-Security-Policy'));
    }

    public function testAnInternalFileIsNotPublic(): void
    {
        $media = $this->upload($this->fixtures->pdf(), false);

        $this->assertNotFound($this->path($media->publicUrl()));
    }

    public function testAFileOfAnUnpublishedProductIsNotPublic(): void
    {
        $media = $this->service->upload(ProductDocuments::SOURCE, $this->product('draft'), $this->fixtures->pdf(), ['public' => true]);

        $this->assertNotFound($this->path($media->publicUrl()));
    }

    public function testAFileOfAnUnknownOwnerIsServedToNobody(): void
    {
        $media = $this->service->upload('unknown', 1, $this->fixtures->pdf(), ['public' => true]);

        $this->assertNotFound($this->path($media->publicUrl()));
        $this->assertNotFound('admin/media/' . $media->public_id, true);
    }

    public function testAnUnknownIdIsNotFound(): void
    {
        $this->assertNotFound('files/01J0000000000000000000000A/x.pdf');
    }

    public function testTheNameSegmentDoesNotMatter(): void
    {
        $media = $this->upload($this->fixtures->pdf());

        $this->get('files/' . $media->public_id . '/anything.pdf')->assertStatus(200);
    }

    public function testStaffWithCatalogAccessSeeInternalFiles(): void
    {
        $media  = $this->upload($this->fixtures->pdf(), false);
        $result = $this->actingAs($this->admin())->get('admin/media/' . $media->public_id);

        $result->assertStatus(200);
        $this->assertSame('private, no-cache', $result->response()->getHeaderLine('Cache-Control'));
        $this->assertSame(FileServer::PDF_POLICY, $result->response()->getHeaderLine('Content-Security-Policy'));

        $download = $this->actingAs($this->admin())->get('admin/media/' . $media->public_id . '?download=1');
        $this->assertStringStartsWith('attachment;', $download->response()->getHeaderLine('Content-Disposition'));
    }

    public function testStaffWithoutCatalogAccessDoNot(): void
    {
        $media = $this->upload($this->fixtures->pdf(), false);
        $user  = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->expectException(PageNotFoundException::class);

        $this->actingAs($user)->get('admin/media/' . $media->public_id);
    }

    public function testGuestsAreSentToSignIn(): void
    {
        $media = $this->upload($this->fixtures->pdf(), false);

        $result = $this->get('admin/media/' . $media->public_id);

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testARangeIsServedForPlayers(): void
    {
        $media  = $this->upload($this->fixtures->mp4());
        $size   = $media->size;
        $result = $this->withHeaders(['Range' => 'bytes=4-11'])->get($this->path($media->publicUrl()));

        $result->assertStatus(206);
        $response = $result->response();
        $this->assertSame('video/mp4', $response->getHeaderLine('Content-Type'));
        $this->assertSame('bytes 4-11/' . $size, $response->getHeaderLine('Content-Range'));
        $this->assertSame('8', $response->getHeaderLine('Content-Length'));
        $this->assertSame('bytes', $response->getHeaderLine('Accept-Ranges'));
        $this->assertSame('ftypmp42', $this->body($result));

        $outside = $this->withHeaders(['Range' => 'bytes=' . $size . '-'])->get($this->path($media->publicUrl()));
        $outside->assertStatus(416);
        $this->assertSame('bytes */' . $size, $outside->response()->getHeaderLine('Content-Range'));
        $this->assertSame('', $this->body($outside));
    }

    public function testARepeatedRequestIsNotModified(): void
    {
        $media = $this->upload($this->fixtures->pdf());
        $first = $this->get($this->path($media->publicUrl()))->response();
        $etag  = $first->getHeaderLine('ETag');

        $this->assertMatchesRegularExpression('/\A"[0-9a-f]{32}"\z/', $etag);
        $this->assertNotSame('', $first->getHeaderLine('Last-Modified'));

        $again = $this->withHeaders(['If-None-Match' => $etag])->get($this->path($media->publicUrl()));
        $again->assertStatus(304);
        $this->assertSame('', $this->body($again));

        $since = $this->withHeaders(['If-Modified-Since' => $first->getHeaderLine('Last-Modified')])->get($this->path($media->publicUrl()));
        $since->assertStatus(304);

        // An outdated If-Range gets the whole file
        $whole = $this->withHeaders(['Range' => 'bytes=0-3', 'If-Range' => '"old"'])->get($this->path($media->publicUrl()));
        $whole->assertStatus(200);
    }

    public function testAFileMissingFromTheStoreIsNotFound(): void
    {
        $media = $this->upload($this->fixtures->pdf());
        $this->service->store()->delete($media->file_key);

        $this->assertNotFound($this->path($media->publicUrl()));
    }

    private function product(string $status): int
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);

        return (new ProductService())->create(
            ['tax_class_id' => $taxClassId, 'status' => $status],
            [Locales::default() => ['name' => 'Linen tote ' . $status . bin2hex(random_bytes(2))]],
            ['sku' => 'DOC-' . bin2hex(random_bytes(3)), 'price_gross' => 1900],
        );
    }

    private function upload(string $file, bool $public = true): Media
    {
        return $this->service->upload(ProductDocuments::SOURCE, $this->productId, $file, ['public' => $public]);
    }

    /**
     * The path of a URL, for the test request.
     */
    private function path(string $url): string
    {
        return ltrim((string) parse_url($url, PHP_URL_PATH), '/') . (str_contains($url, '?') ? '?' . parse_url($url, PHP_URL_QUERY) : '');
    }

    private function body(TestResponse $result): string
    {
        $response = $result->response();
        $this->assertInstanceOf(FileResponse::class, $response);

        ob_start();
        $response->sendBody();

        return (string) ob_get_clean();
    }

    private function assertNotFound(string $path, bool $asAdmin = false): void
    {
        try {
            $asAdmin ? $this->actingAs($this->admin())->get($path) : $this->get($path);
            $this->fail('Served ' . $path);
        } catch (PageNotFoundException $e) {
            $this->assertSame(404, $e->getCode());
        }
    }
}
