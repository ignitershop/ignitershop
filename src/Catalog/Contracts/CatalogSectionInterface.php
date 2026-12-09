<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Contracts;

/**
 * A part of the shop that catalog:export writes next to the catalog and
 * catalog:import brings back: the shop's settings, its content pages, …
 * Register a class in Config\Catalog::$sections, from the owning domain's
 * Config/Registrar.php (a list, so it is appended).
 *
 * The exporter puts export()['data'] under key() in the JSON and copies
 * export()['files'] next to it; the importer calls import() with the data
 * under key(), after the products, when the file has that key.
 */
interface CatalogSectionInterface
{
    /**
     * The top-level key in the catalog JSON, e.g. `settings`.
     */
    public function key(): string;

    /**
     * The section's data and the files to copy into the export directory.
     * Empty data leaves the key out of the export.
     *
     * @return array{data: array<array-key, mixed>, files: array<string, string>} files: target relative to the export directory => source path
     */
    public function export(): array;

    /**
     * Brings the data back. $directory is the import directory the
     * exported files are relative to; a file must be read only from inside
     * it (CatalogImporter::fileInside()).
     *
     * @param array<array-key, mixed> $data
     *
     * @return list<string> what was done or skipped, line by line
     */
    public function import(array $data, string $directory): array;
}
