<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Engraving is a feature of one shop, built as that shop's own package on
 * the platform's extension points (inquiry types, product extensions,
 * product page slots). The platform must not name it again, nor that
 * shop's packages, nor the add-ons, which register themselves: this test
 * scans the package's code, assets, docs and metadata and lists every hit.
 *
 * Paths are relative to the package root, so the test runs in the
 * installation's suite and in the package's standalone suite alike.
 *
 * @internal
 */
final class NoShopFeaturesInCoreTest extends CIUnitTestCase
{
    private const string PATTERN = '/engrav|gravír|gravir/iu';

    /**
     * The add-ons and the packages of one installation (its namespace and
     * brand).
     */
    private const string ADD_ON_PATTERN = '/comgate|packeta|meilisearch|heureka|madebyklapak|made ?by ?klap/iu';

    /**
     * Directories and files of the package that are scanned.
     *
     * @var list<string>
     */
    private const array SCANNED = ['src', 'resources', 'public', 'docs', 'README.md', 'composer.json'];

    /**
     * Paths that may name engraving, as regular expressions on the path
     * relative to the package root.
     *
     * @var list<string>
     */
    private const array EXCLUDED = [];

    /**
     * Paths that may name an add-on, as regular expressions on the path
     * relative to the package root. Code never does; these documents list
     * the available add-ons or point to one as the reference
     * implementation of an extension point.
     *
     * @var list<string>
     */
    private const array ADD_ON_EXCLUDED = [
        // `suggest`: the add-ons a shop may want
        '#^composer\.json$#',
        // The list of add-ons and the page of the search engine add-on
        '#^docs/add-ons\.md$#',
        '#^docs/meilisearch\.md$#',
        // The settings of the add-ons, next to the platform's
        '#^docs/configuration\.md$#',
        // Pages that name an add-on as an example or as the reference
        // implementation of an extension point
        '#^docs/(building-a-shop|domain-model|extension-points|feeds|index|install-data|payments|public-api|quick-start|roadmap|search|seller-settings|shipping-carriers)\.md$#',
    ];

    public function testThePlatformNeverNamesEngraving(): void
    {
        $hits = $this->hits(self::PATTERN, self::EXCLUDED);

        $this->assertSame([], $hits, "The platform names engraving, a feature of one shop:\n" . implode("\n", $hits));
    }

    public function testThePlatformNeverNamesAnAddOnOrAnInstallation(): void
    {
        $hits = $this->hits(self::ADD_ON_PATTERN, self::ADD_ON_EXCLUDED);

        $this->assertSame([], $hits, "The platform names an add-on or an installation's package:\n" . implode("\n", $hits));
    }

    /**
     * Every line of the scanned files outside $excluded that matches
     * $pattern.
     *
     * @param list<string> $excluded
     *
     * @return list<string> "path:line: text"
     */
    private function hits(string $pattern, array $excluded): array
    {
        $hits = [];

        foreach ($this->files() as $path) {
            if (array_any($excluded, static fn (string $exclude): bool => preg_match($exclude, $path) === 1)) {
                continue;
            }

            $lines = file(dirname(__DIR__, 3) . '/' . $path) ?: [];

            foreach ($lines as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $hits[] = $path . ':' . ($number + 1) . ': ' . trim($line);
                }
            }
        }

        return $hits;
    }

    /**
     * @return list<string> paths relative to the package root
     */
    private function files(): array
    {
        $root  = dirname(__DIR__, 3);
        $files = [];

        foreach (self::SCANNED as $entry) {
            $path = $root . '/' . $entry;

            if (is_file($path)) {
                $files[] = $entry;

                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
                }
            }
        }

        $this->assertContains('src/Core/helpers.php', $files);

        return $files;
    }
}
