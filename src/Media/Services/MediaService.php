<?php

declare(strict_types=1);

namespace IgniterShop\Media\Services;

use Closure;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;
use finfo;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Media\Config\Media as MediaConfig;
use IgniterShop\Media\Contracts\FileStoreInterface;
use IgniterShop\Media\Contracts\MediaSourceInterface;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Exceptions\MediaException;
use IgniterShop\Media\Libraries\FileName;
use IgniterShop\Media\Libraries\MediaTypes;
use IgniterShop\Media\Models\MediaModel;
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * Stored files of any owner: upload, rename, publish, reorder and delete,
 * the file in the store included.
 *
 * An upload is checked by its content, never by what the client says: its
 * type is read with finfo and must be one of the accepted ones, and the
 * stored file gets a random name with the extension of that type. The
 * uploaded name is kept only to show and to name a download.
 *
 * A staff member's changes are written to the audit log against the owner
 * (e.g. `product.updated` with `file`, `title` or `public` of a file).
 *
 * @internal
 */
final readonly class MediaService
{
    private MediaConfig $config;
    private FileStoreInterface $store;
    private MediaModel $media;
    private MediaTypes $types;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?MediaConfig $config = null, ?FileStoreInterface $store = null, ?MediaModel $media = null)
    {
        $this->config = $config ?? config(MediaConfig::class);
        $this->store  = $store ?? self::makeStore($this->config);
        $this->media  = $media ?? model(MediaModel::class, false);
        $this->types  = new MediaTypes($this->config);
        $this->db     = Database::connect();
    }

    public static function makeStore(MediaConfig $config): FileStoreInterface
    {
        $class = $config->store;
        $store = new $class($config);

        if (! $store instanceof FileStoreInterface) {
            throw new MediaException(['store' => 'Config\Media::$store must implement FileStoreInterface.']);
        }

        return $store;
    }

    public function store(): FileStoreInterface
    {
        return $this->store;
    }

    public function types(): MediaTypes
    {
        return $this->types;
    }

    public function config(): MediaConfig
    {
        return $this->config;
    }

    /**
     * Stores a file as the owner's last one.
     *
     * @param string|UploadedFile                                      $file    an upload, or a readable local file (imports)
     * @param array{title?: string|null, public?: bool, name?: string} $options name: the file name to keep for a local file
     *
     * @throws MediaException
     */
    public function upload(string $source, int $sourceId, string|UploadedFile $file, array $options = []): Media
    {
        if ($file instanceof UploadedFile) {
            if (! $file->isValid()) {
                throw MediaException::withErrors(['file' => $file->getErrorString()]);
            }

            $path = $file->getTempName();
            $name = $file->getClientName();
        } else {
            $path = $file;
            $name = $options['name'] ?? basename($file);
        }

        $name = FileName::clean($name);
        $type = $this->inspect($path, $name);
        $key  = $this->store->put($path, $type['extension']);

        try {
            $id = $this->transaction(function () use ($source, $sourceId, $name, $key, $type, $path, $options): int {
                $id = $this->media->insert([
                    'public_id'     => (new Uuid())->ulid()->toBase32(),
                    'source'        => $source,
                    'source_id'     => $sourceId,
                    'title'         => self::cleanTitle($options['title'] ?? null),
                    'original_name' => $name,
                    'file_key'      => $key,
                    'mime'          => $type['mime'],
                    'size'          => (int) filesize($path),
                    'is_public'     => ($options['public'] ?? false) ? 1 : 0,
                    'position'      => $this->nextPosition($source, $sourceId),
                    'uploaded_by'   => AuditLogger::currentUserId(),
                ]);

                if ($id === false) {
                    throw MediaException::withErrors($this->media->errors());
                }

                return (int) $id;
            });
        } catch (Throwable $e) {
            $this->store->delete($key);

            throw $e;
        }

        /** @var Media $media */
        $media = $this->media->find($id);
        $this->audit($media, ['file' => ['from' => null, 'to' => $name]]);

        return $media;
    }

    /**
     * Changes a file's title and whether it is public.
     *
     * @param array{title?: string|null, public?: bool} $changes
     *
     * @throws MediaException
     */
    public function update(Media $media, array $changes): Media
    {
        $row = [];

        if (array_key_exists('title', $changes)) {
            $row['title'] = self::cleanTitle($changes['title']);
        }

        if (array_key_exists('public', $changes)) {
            $row['is_public'] = $changes['public'] ? 1 : 0;
        }

        if ($row === []) {
            return $media;
        }

        if (! $this->media->update($media->id, $row)) {
            throw MediaException::withErrors($this->media->errors());
        }

        /** @var Media $updated */
        $updated = $this->media->find($media->id);
        $diff    = [];

        if ($updated->title !== $media->title) {
            $diff['file title (' . $media->original_name . ')'] = ['from' => $media->title, 'to' => $updated->title];
        }

        if ($updated->is_public !== $media->is_public) {
            $diff['file public (' . $media->original_name . ')'] = ['from' => $media->is_public, 'to' => $updated->is_public];
        }

        $this->audit($media, $diff);

        return $updated;
    }

    /**
     * Puts the owner's files in the given order (ids, first first) and
     * numbers them 0, 1, 2, … Files left out keep their order after them;
     * ids of other owners are ignored.
     *
     * @param list<int> $ids
     */
    public function reorder(string $source, int $sourceId, array $ids): void
    {
        $current = array_map(static fn (Media $media): int => (int) $media->id, $this->media->ofSource($source, $sourceId));
        $ordered = array_values(array_unique(array_intersect($ids, $current)));
        $order   = [...$ordered, ...array_values(array_diff($current, $ordered))];

        $this->transaction(fn () => $this->renumber($order));
    }

    /**
     * Deletes a file: its row, then the file in the store.
     */
    public function delete(Media $media): void
    {
        $this->transaction(function () use ($media): void {
            $this->media->delete($media->id);
            $this->renumber(array_map(static fn (Media $other): int => (int) $other->id, $this->media->ofSource($media->source, $media->source_id)));
        });

        $this->store->delete($media->file_key);
        $this->audit($media, ['file' => ['from' => $media->original_name, 'to' => null]]);
    }

    /**
     * Deletes every file of an owner, e.g. when the owner is deleted.
     */
    public function deleteAllOf(string $source, int $sourceId): int
    {
        $files = $this->media->ofSource($source, $sourceId);

        if ($files === []) {
            return 0;
        }

        $this->media->whereIn('id', array_map(static fn (Media $media): int => (int) $media->id, $files))->delete();

        foreach ($files as $media) {
            $this->store->delete($media->file_key);
        }

        return count($files);
    }

    /**
     * Files of one owner in display order.
     *
     * @return list<Media>
     */
    public function listOf(string $source, int $sourceId, bool $publicOnly = false): array
    {
        return $this->media->ofSource($source, $sourceId, $publicOnly);
    }

    /**
     * A file of the given owner, or null.
     */
    public function findOf(string $source, int $sourceId, int $id): ?Media
    {
        $media = $this->media->where('source', $source)->where('source_id', $sourceId)->find($id);

        return $media instanceof Media ? $media : null;
    }

    public function findByPublicId(string $publicId): ?Media
    {
        return $this->media->findByPublicId($publicId);
    }

    /**
     * The registered owner of a file's source, or null for an unknown one.
     */
    public function sourceOf(Media $media): ?MediaSourceInterface
    {
        $class = $this->config->sources[$media->source] ?? null;

        if ($class === null || ! class_exists($class)) {
            return null;
        }

        $source = new $class();

        return $source instanceof MediaSourceInterface ? $source : null;
    }

    /**
     * What the upload area says about accepted files: types and size.
     */
    public function limits(): string
    {
        return lang('Media.limits', [
            strtoupper(implode(', ', $this->types->extensions())),
            MediaTypes::formatSize($this->config->maxBytes),
        ]);
    }

    /**
     * Checks a file's size and type.
     *
     * @return array{mime: string, extension: string}
     *
     * @throws MediaException
     */
    private function inspect(string $path, string $name): array
    {
        $size = is_file($path) ? filesize($path) : false;

        if ($size === false || $size === 0) {
            throw MediaException::refused('missing');
        }

        if ($size > $this->config->maxBytes) {
            throw MediaException::refused('tooLarge', [MediaTypes::formatSize($this->config->maxBytes)]);
        }

        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $type     = is_string($detected) ? $this->types->resolve($detected, pathinfo($name, PATHINFO_EXTENSION), $path) : null;

        if ($type === null) {
            throw MediaException::refused('type', [strtoupper(implode(', ', $this->types->extensions()))]);
        }

        return $type;
    }

    private function nextPosition(string $source, int $sourceId): int
    {
        $row = $this->db->table('media')
            ->selectMax('position', 'last')
            ->where('source', $source)
            ->where('source_id', $sourceId)
            ->get()
            ->getRowArray();

        return $row === null || $row['last'] === null ? 0 : (int) $row['last'] + 1;
    }

    /**
     * @param list<int> $ids in their new order
     */
    private function renumber(array $ids): void
    {
        foreach ($ids as $position => $id) {
            $this->db->table('media')->where('id', $id)->update(['position' => $position]);
        }
    }

    /**
     * @param array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}> $changes
     */
    private function audit(Media $media, array $changes): void
    {
        if ($changes === [] || AuditLogger::currentUserId() === null) {
            return;
        }

        (new AuditLogger())->log($media->source . '.updated', $media->source, $media->source_id, $changes);
    }

    /**
     * @template T
     *
     * @param Closure(): T $callback
     *
     * @return T
     */
    private function transaction(Closure $callback): mixed
    {
        $this->db->transException(true)->transBegin();

        try {
            $result = $callback();
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        } finally {
            $this->db->transException(false);
        }
    }

    private static function cleanTitle(?string $title): ?string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $title));

        return $title === '' ? null : mb_substr($title, 0, 255);
    }
}
