<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Compares the language files of a package across its locales: every file
 * and every key in one locale's folder must exist in every other's, with
 * the same placeholders (`{0}`, `{name}`), so no language ships with a gap
 * that shows a raw key or loses a value. A package checks itself in its
 * own tests:
 *
 *     $this->assertSame([], Translations::gaps(__DIR__ . '/../../src'));
 *
 * Every `Language` folder under the directory is checked; its locales are
 * its subfolders (`en`, `sk`, …). A list (`['First step', 'Second step']`)
 * counts as one value, since languages may need more or fewer items.
 */
final class Translations
{
    /**
     * @param string $directory the package's source folder
     *
     * @return list<string> one line per gap: `path key: problem`
     */
    public static function gaps(string $directory): array
    {
        $gaps = [];

        foreach (self::languageFolders($directory) as $folder) {
            $locales = self::locales($folder);
            $files   = [];

            foreach ($locales as $locale) {
                foreach (glob($folder . '/' . $locale . '/*.php') ?: [] as $file) {
                    $files[basename($file)] = true;
                }
            }

            ksort($files);

            foreach (array_keys($files) as $file) {
                array_push($gaps, ...self::compare($folder, $file, $locales));
            }
        }

        return $gaps;
    }

    /**
     * @param list<string> $locales
     *
     * @return list<string>
     */
    private static function compare(string $folder, string $file, array $locales): array
    {
        $gaps    = [];
        $strings = [];

        foreach ($locales as $locale) {
            $path = $folder . '/' . $locale . '/' . $file;

            if (! is_file($path)) {
                $gaps[] = $path . ': missing';

                continue;
            }

            $lines            = require $path;
            $strings[$locale] = is_array($lines) ? self::flatten($lines) : [];
        }

        foreach ($strings as $locale => $lines) {
            foreach ($strings as $other => $otherLines) {
                if ($other === $locale) {
                    continue;
                }

                foreach ($lines as $key => $value) {
                    $path = $folder . '/' . $other . '/' . $file;

                    if (! array_key_exists($key, $otherLines)) {
                        $gaps[] = $path . ' ' . $key . ': missing (in ' . $locale . ')';
                    } elseif ($locale < $other && self::placeholders($value) !== self::placeholders($otherLines[$key])) {
                        $gaps[] = $path . ' ' . $key . ': placeholders differ from ' . $locale;
                    }
                }
            }
        }

        return $gaps;
    }

    /**
     * @param array<array-key, mixed> $lines
     *
     * @return array<string, mixed> dotted key => string, or list of strings
     */
    private static function flatten(array $lines, string $prefix = ''): array
    {
        $flat = [];

        foreach ($lines as $key => $value) {
            $name = $prefix . $key;

            if (is_array($value) && ! array_is_list($value)) {
                $flat += self::flatten($value, $name . '.');
            } else {
                $flat[$name] = $value;
            }
        }

        return $flat;
    }

    /**
     * The placeholder names of a line (`{0}`, `{name}`, `{0, plural, …}`).
     *
     * @return list<string>
     */
    private static function placeholders(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        // Not the bodies of a plural's or a select's cases (`one{# item}`, `=0{nobody}`)
        preg_match_all('/(?<![\w=])\{\s*(\w+)\s*[,}]/', $value, $matches);

        $names = array_values(array_unique($matches[1]));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function languageFolders(string $directory): array
    {
        $folders = [];
        $items   = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isDir() && $item->getFilename() === 'Language') {
                $folders[] = $item->getPathname();
            }
        }

        sort($folders);

        return $folders;
    }

    /**
     * @return list<string>
     */
    private static function locales(string $folder): array
    {
        $locales = [];

        foreach (new FilesystemIterator($folder) as $item) {
            if ($item->isDir()) {
                $locales[] = $item->getFilename();
            }
        }

        sort($locales);

        return $locales;
    }
}
