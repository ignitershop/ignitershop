<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Catalog\Services\CatalogExporter;
use IgniterShop\Catalog\Services\CatalogImporter;

/**
 * Writes the catalog into a directory: a JSON file in the format of
 * catalog:import and the original image files under images/, plus the
 * shop's settings, content and pages (Config\Catalog::$sections) with the
 * pictures they use under public/. Importing that directory into an empty
 * shop brings up the same shop.
 *
 * @internal
 */
final class CatalogExport extends BaseCommand
{
    use ResolvesPath;

    protected $group       = 'Catalog';
    protected $name        = 'catalog:export';
    protected $description = 'Exports categories and products with their images, and the shop\'s settings, content and pages, into a directory, for catalog:import.';
    protected $usage       = 'catalog:export <directory> [--file catalog.json] [--all] [--no-settings]';
    protected $arguments   = [
        'directory' => 'Where to write the JSON file and the images; created when missing.',
    ];
    protected $options = [
        '--file'        => 'Name of the JSON file (default: catalog.json).',
        '--all'         => 'Also drafts, archived products and hidden categories.',
        '--no-settings' => 'Only the catalog, without the shop\'s settings, content and pages.',
    ];

    public function run(array $params): int
    {
        $directory = rtrim($this->resolvePath((string) ($params[0] ?? '')), '/');
        $file      = $this->option($params, 'file');
        $file      = is_string($file) && $file !== '' ? basename($file) : 'catalog.json';

        if ($directory === '') {
            CLI::error(lang('Catalog.export.noDirectory'));

            return EXIT_USER_INPUT;
        }

        if (! is_dir($directory) && ! mkdir($directory, 0o755, true) && ! is_dir($directory)) {
            CLI::error(lang('Catalog.export.notWritable', [$directory]));

            return EXIT_ERROR;
        }

        $export = (new CatalogExporter())->export($this->option($params, 'all') !== null, $this->option($params, 'no-settings') === null);
        $copied = 0;

        foreach ($export['files'] as $target => $source) {
            $path = $directory . '/' . $target;

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0o755, true);
            }

            if (copy($source, $path)) {
                $copied++;
            } else {
                CLI::write(lang('Catalog.export.copyFailed', [$source]), 'yellow');
            }
        }

        $json = json_encode($export['catalog'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (file_put_contents($directory . '/' . $file, $json . "\n") === false) {
            CLI::error(lang('Catalog.export.notWritable', [$directory . '/' . $file]));

            return EXIT_ERROR;
        }

        CLI::write(lang('Catalog.export.done', [
            count($export['catalog']['categories']),
            count($export['catalog']['products']),
            $copied,
            $directory . '/' . $file,
        ]), 'green');

        $sections = array_values(array_diff(array_keys($export['catalog']), CatalogImporter::KEYS));

        if ($sections !== []) {
            CLI::write(lang('Catalog.export.sections', [implode(', ', $sections)]), 'green');
        }

        return EXIT_SUCCESS;
    }
}
