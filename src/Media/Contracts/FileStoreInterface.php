<?php

declare(strict_types=1);

namespace IgniterShop\Media\Contracts;

use RuntimeException;

/**
 * Where stored files live. The default is the local disk
 * (IgniterShop\Media\Libraries\LocalFileStore); an installation can keep them in
 * object storage by registering another class in Config\Media::$store.
 *
 * A key is chosen by the store and is the only thing the database keeps.
 * It never comes from a user.
 */
interface FileStoreInterface
{
    /**
     * Copies a readable local file into the store under a new random key
     * ending in the given extension.
     *
     * @throws RuntimeException when it cannot be written
     */
    public function put(string $sourcePath, string $extension): string;

    public function exists(string $key): bool;

    /**
     * Size in bytes.
     *
     * @throws RuntimeException when the file is missing
     */
    public function size(string $key): int;

    /**
     * Unix time of the last change.
     *
     * @throws RuntimeException when the file is missing
     */
    public function lastModified(string $key): int;

    /**
     * A readable, seekable stream of the file's content. The caller closes it.
     *
     * @return resource
     *
     * @throws RuntimeException when the file is missing
     */
    public function readStream(string $key);

    /**
     * Removes the file; a missing file is not an error.
     */
    public function delete(string $key): void;
}
