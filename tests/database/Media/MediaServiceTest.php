<?php

declare(strict_types=1);

namespace Tests\Database\Media;

use IgniterShop\Media\Config\Media as MediaConfig;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Exceptions\MediaException;
use IgniterShop\Media\Libraries\LocalFileStore;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Testing\DatabaseTestCase;
use Tests\Support\Media\MediaFixtures;

/**
 * Storing, ordering and deleting files, the files on disk included.
 *
 * @internal
 */
final class MediaServiceTest extends DatabaseTestCase
{
    private MediaFixtures $fixtures;
    private MediaConfig $config;
    private MediaService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new MediaFixtures();
        $this->config   = $this->fixtures->config();
        $this->service  = new MediaService($this->config);
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();

        parent::tearDown();
    }

    public function testAnUploadIsStoredUnderARandomNameOfItsRealType(): void
    {
        // A PDF sent as .txt is a PDF: the content decides
        $media = $this->service->upload('test', 7, $this->fixtures->pdf('manual.txt'), ['title' => '  Návod   k pru ', 'public' => true]);

        $this->assertMatchesRegularExpression('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $media->public_id);
        $this->assertMatchesRegularExpression(LocalFileStore::KEY_PATTERN, $media->file_key);
        $this->assertStringEndsWith('.pdf', $media->file_key);
        $this->assertSame('application/pdf', $media->mime);
        $this->assertSame('manual.txt', $media->original_name);
        $this->assertSame('Návod k pru', $media->title);
        $this->assertTrue($media->is_public);
        $this->assertSame(0, $media->position);
        $this->assertSame((int) filesize($this->fixtures->root() . 'in/manual.txt'), $media->size);
        $this->assertSame([str_replace('/', DIRECTORY_SEPARATOR, $media->file_key)], $this->fixtures->storedFiles());
        $this->assertSame('pdf', $media->kind());

        // The uploaded file itself is left alone
        $this->assertFileExists($this->fixtures->root() . 'in/manual.txt');
    }

    public function testAFileNameKeepsOnlyItsLastPart(): void
    {
        $media = $this->service->upload('test', 7, $this->fixtures->text(), ['name' => '../../etc/Popis výrobku.txt']);

        $this->assertSame('Popis výrobku.txt', $media->original_name);
        $this->assertNull($media->title);
        $this->assertFalse($media->is_public);
        $this->assertSame('Popis výrobku.txt', $media->label());
    }

    public function testRefusedFilesLeaveNothingBehind(): void
    {
        foreach ([$this->fixtures->html('page.pdf'), $this->fixtures->svg(), $this->fixtures->write('empty.pdf', ''), $this->fixtures->root() . 'in/missing.pdf'] as $file) {
            try {
                $this->service->upload('test', 7, $file);
                $this->fail('Accepted ' . basename($file));
            } catch (MediaException $e) {
                $this->assertArrayHasKey('file', $e->getErrors());
            }
        }

        $this->assertSame([], $this->fixtures->storedFiles());
        $this->dontSeeInDatabase('media', ['source' => 'test']);
    }

    public function testATooLargeFileIsRefused(): void
    {
        $this->config->maxBytes = 10;

        $this->expectException(MediaException::class);
        $this->expectExceptionMessage(lang('Media.errors.tooLarge', ["10\u{a0}B"]));

        (new MediaService($this->config))->upload('test', 7, $this->fixtures->pdf());
    }

    public function testATypeOutsideTheAllowListIsRefused(): void
    {
        $this->config->allowed = 'pdf';

        $this->expectException(MediaException::class);

        (new MediaService($this->config))->upload('test', 7, $this->fixtures->png());
    }

    public function testFilesAreNumberedPerOwnerAndReordered(): void
    {
        $first  = $this->service->upload('test', 7, $this->fixtures->pdf('a.pdf'));
        $second = $this->service->upload('test', 7, $this->fixtures->text('b.txt'));
        $third  = $this->service->upload('test', 7, $this->fixtures->csv('c.csv'));
        $other  = $this->service->upload('test', 8, $this->fixtures->pdf('d.pdf'));

        $this->assertSame([0, 1, 2], [$first->position, $second->position, $third->position]);
        $this->assertSame(0, $other->position);
        $this->assertSame('text/csv', $third->mime);

        // Ids of another owner and unknown ones are ignored; the rest follow
        $this->service->reorder('test', 7, [(int) $third->id, (int) $other->id, 999_999, (int) $first->id]);

        $this->assertSame(['c.csv', 'a.pdf', 'b.txt'], $this->names('test', 7));
        $this->seeInDatabase('media', ['id' => $other->id, 'position' => 0]);
    }

    public function testDeleteRemovesTheFileAndRenumbers(): void
    {
        $first  = $this->service->upload('test', 7, $this->fixtures->pdf('a.pdf'));
        $second = $this->service->upload('test', 7, $this->fixtures->text('b.txt'));
        $path   = (new LocalFileStore($this->config))->path($first->file_key);

        $this->assertFileExists($path);

        $this->service->delete($first);

        $this->assertFileDoesNotExist($path);
        $this->dontSeeInDatabase('media', ['id' => $first->id]);
        $this->seeInDatabase('media', ['id' => $second->id, 'position' => 0]);
        $this->assertSame([str_replace('/', DIRECTORY_SEPARATOR, $second->file_key)], $this->fixtures->storedFiles());
    }

    public function testDeleteAllOfAnOwnerRemovesTheirFilesOnly(): void
    {
        $this->service->upload('test', 7, $this->fixtures->pdf('a.pdf'));
        $this->service->upload('test', 7, $this->fixtures->text('b.txt'));
        $kept = $this->service->upload('test', 8, $this->fixtures->pdf('c.pdf'));

        $this->assertSame(2, $this->service->deleteAllOf('test', 7));

        $this->assertSame([], $this->service->listOf('test', 7));
        $this->assertSame([str_replace('/', DIRECTORY_SEPARATOR, $kept->file_key)], $this->fixtures->storedFiles());
    }

    public function testTitleAndVisibilityChange(): void
    {
        $media   = $this->service->upload('test', 7, $this->fixtures->pdf());
        $updated = $this->service->update($media, ['title' => ' Certifikát CE ', 'public' => true]);

        $this->assertSame('Certifikát CE', $updated->title);
        $this->assertTrue($updated->is_public);
        $this->assertSame([(int) $media->id], array_map(static fn (Media $item): int => (int) $item->id, $this->service->listOf('test', 7, true)));

        $cleared = $this->service->update($updated, ['title' => '', 'public' => false]);
        $this->assertNull($cleared->title);
        $this->assertSame([], $this->service->listOf('test', 7, true));
    }

    public function testFilesAreFoundByOwnerAndPublicId(): void
    {
        $media = $this->service->upload('test', 7, $this->fixtures->pdf());

        $this->assertSame((int) $media->id, (int) $this->service->findOf('test', 7, (int) $media->id)?->id);
        $this->assertNull($this->service->findOf('test', 8, (int) $media->id));
        $this->assertNull($this->service->findOf('other', 7, (int) $media->id));
        $this->assertSame((int) $media->id, (int) $this->service->findByPublicId($media->public_id)?->id);
        $this->assertNull($this->service->findByPublicId(strtolower($media->public_id)));
        $this->assertNull($this->service->findByPublicId("' OR 1=1 --"));
    }

    public function testAKeyCannotLeaveTheStore(): void
    {
        $store = new LocalFileStore($this->config);

        $this->assertFalse($store->exists('../../.env'));
        $this->assertFalse($store->exists('ab/cd/' . str_repeat('a', 32) . '.pdf/../../x'));
        $store->delete('../../composer.json');
        $this->assertFileExists(ROOTPATH . 'composer.json');
    }

    /**
     * @return list<string>
     */
    private function names(string $source, int $sourceId): array
    {
        return array_map(static fn (Media $media): string => $media->original_name, $this->service->listOf($source, $sourceId));
    }
}
