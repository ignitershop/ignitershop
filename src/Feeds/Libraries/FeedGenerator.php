<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Libraries;

use Closure;
use Generator;
use IgniterShop\Feeds\Config\Feeds;
use IgniterShop\Feeds\Data\FeedItem;
use IgniterShop\Feeds\Data\FeedRun;
use RuntimeException;
use Throwable;
use XMLWriter;

/**
 * Writes feeds into the cache directory and tells how fresh they are.
 *
 * A feed is written to a temporary file and renamed into place, so a
 * request reading it during a regeneration still gets the whole old file.
 * XMLWriter writes straight to that file and is flushed every few items,
 * so memory stays flat however large the catalog is.
 *
 * @internal
 */
final readonly class FeedGenerator
{
    private const int FLUSH_EVERY = 100;

    private Feeds $config;
    private FeedRegistry $registry;

    /**
     * Creates the item source for a run; replaceable in tests.
     *
     * @var Closure(): FeedItemSource
     */
    private Closure $sourceFactory;

    /**
     * @param (Closure(): FeedItemSource)|null $sourceFactory
     */
    public function __construct(?Feeds $config = null, ?FeedRegistry $registry = null, ?Closure $sourceFactory = null)
    {
        $this->config        = $config ?? config(Feeds::class);
        $this->registry      = $registry ?? new FeedRegistry($this->config);
        $this->sourceFactory = $sourceFactory ?? fn (): FeedItemSource => new FeedItemSource($this->config);
    }

    /**
     * @throws RuntimeException when the file cannot be written
     */
    public function generate(string $id): FeedRun
    {
        $driver = $this->registry->driver($id);
        $source = ($this->sourceFactory)();
        $start  = microtime(true);
        $this->ensureDirectory();

        $temporary = $this->path($id) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $xml       = new XMLWriter();

        if (! $xml->openUri($temporary)) {
            throw new RuntimeException('Cannot write ' . $temporary . '.');
        }

        try {
            $xml->setIndent(true);
            $xml->setIndentString('  ');
            $xml->startDocument('1.0', 'UTF-8');
            $count = $driver->write($xml, $this->flushing($xml, $source->items()));
            $xml->endDocument();
            $xml->flush();
        } catch (Throwable $e) {
            $xml->flush();
            self::remove($temporary);

            throw $e;
        }

        if (! rename($temporary, $this->path($id))) {
            self::remove($temporary);

            throw new RuntimeException('Cannot move the feed into ' . $this->path($id) . '.');
        }

        $run = new FeedRun($id, time(), $count, $source->skipped(), round(microtime(true) - $start, 3));
        file_put_contents($this->metaPath($id), json_encode($run->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX);

        return $run;
    }

    /**
     * Whether the cached file exists and is younger than the max age.
     */
    public function isFresh(string $id): bool
    {
        $modified = $this->lastModified($id);

        return $modified !== null && $modified + $this->config->maxAge > time();
    }

    /**
     * Unix time the cached file was written, or null without one.
     */
    public function lastModified(string $id): ?int
    {
        $path = $this->path($id);
        clearstatcache(true, $path);

        if (! is_file($path)) {
            return null;
        }

        $time = filemtime($path);

        return $time === false ? null : $time;
    }

    public function lastRun(string $id): ?FeedRun
    {
        $path = $this->metaPath($id);

        if (! is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? FeedRun::fromArray($data) : null;
    }

    public function path(string $id): string
    {
        if (! FeedRegistry::isValidId($id)) {
            throw new RuntimeException('Invalid feed id.');
        }

        return rtrim($this->config->cachePath, '/') . '/' . $id . '.xml';
    }

    /**
     * Removes the cached file and its statistics.
     */
    public function forget(string $id): void
    {
        self::remove($this->path($id));
        self::remove($this->metaPath($id));
    }

    private function metaPath(string $id): string
    {
        return $this->path($id) . '.json';
    }

    private static function remove(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function ensureDirectory(): void
    {
        $directory = rtrim($this->config->cachePath, '/');

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create ' . $directory . '.');
        }
    }

    /**
     * Passes the items on, flushing the writer's buffer to the file now
     * and then.
     *
     * @param iterable<FeedItem> $items
     *
     * @return Generator<int, FeedItem>
     */
    private function flushing(XMLWriter $xml, iterable $items): Generator
    {
        $count = 0;

        foreach ($items as $item) {
            if (++$count % self::FLUSH_EVERY === 0) {
                $xml->flush();
            }

            yield $item;
        }
    }
}
