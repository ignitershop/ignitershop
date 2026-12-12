<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Catalog\Services\CatalogImporter;
use JsonException;

/**
 * Imports categories and products from a JSON file (see CatalogImporter
 * for the format), and the shop's settings, content and pages when the
 * file has them (a catalog:export of a whole shop). Images are looked up
 * next to the file unless --images says where. --no-settings brings in
 * only the catalog, e.g. a supplier's file into a live shop. A relative path
 * is taken from the project root.
 *
 * @internal
 */
final class CatalogImport extends BaseCommand
{
    use ResolvesPath;

    protected $group       = 'Catalog';
    protected $name        = 'catalog:import';
    protected $description = 'Imports categories and products from a JSON file, and the shop\'s settings, content and pages when it has them; can run again (matches by name and SKU).';
    protected $usage       = 'catalog:import <file.json> [--images <directory>] [--replace-images] [--no-settings]';
    protected $arguments   = [
        'file' => 'The JSON file.',
    ];
    protected $options = [
        '--images'         => 'Directory the image and document paths are relative to (default: the folder of the file).',
        '--replace-images' => 'Replace the images of products that already have some.',
        '--no-settings'    => 'Only the catalog: leave the shop\'s settings, content and pages alone.',
    ];

    public function run(array $params): int
    {
        $file = $this->resolvePath((string) ($params[0] ?? ''));

        if ($file === '' || ! is_file($file) || ! is_readable($file)) {
            CLI::error(lang('Catalog.import.noFile', [$file]));

            return EXIT_USER_INPUT;
        }

        try {
            $catalog = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            CLI::error(lang('Catalog.import.badJson', [$e->getMessage()]));

            return EXIT_USER_INPUT;
        }

        if (! is_array($catalog)) {
            CLI::error(lang('Catalog.import.badJson', ['']));

            return EXIT_USER_INPUT;
        }

        $images   = $this->option($params, 'images');
        $importer = new CatalogImporter();
        $stats    = $importer->import(
            $catalog,
            is_string($images) && $images !== '' ? $this->resolvePath($images) : dirname($file),
            $this->option($params, 'replace-images') !== null,
            $this->option($params, 'no-settings') === null,
        );

        foreach ($importer->log as $line) {
            CLI::write($line, 'yellow');
        }

        CLI::write(lang('Catalog.import.done', [$stats['categories'], $stats['created'], $stats['updated'], $stats['images'], $stats['failed'], $stats['documents']]), $stats['failed'] === 0 ? 'green' : 'yellow');

        return $stats['failed'] === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
