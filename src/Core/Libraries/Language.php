<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\Language\Language as BaseLanguage;
use IgniterShop\Core\Config\Texts;
use Override;

/**
 * The framework's Language with a fixed place for text overrides.
 *
 * Language files of the same name are merged from every namespace and a
 * file read later wins key by key. This class reads the files of the
 * namespaces in Texts::$overrides after all the others and before the
 * application's, so a country pack can replace single texts of the
 * platform whatever order the namespaces were registered in.
 */
class Language extends BaseLanguage
{
    /**
     * @return array<string, array<string, array<string, string>|string>|list<string>|string>
     */
    #[Override]
    protected function requireFile(string $path): array
    {
        $strings = [];

        foreach ($this->ordered(service('locator')->search($path, 'php', false), $path) as $file) {
            if (is_file($file)) {
                $loaded = require $file;

                if (is_array($loaded)) {
                    /** @var array<string, array<string, array<string, string>|string>|list<string>|string> $loaded */
                    $strings[] = $loaded;
                }
            }
        }

        if (count($strings) > 1) {
            $base = array_shift($strings);

            return array_replace_recursive($base, ...$strings);
        }

        return $strings[0] ?? [];
    }

    /**
     * The files in the order they are merged: everything else, then the
     * overriding namespaces in the configured order, then the application.
     *
     * @param list<string> $files what the locator found
     * @param string       $path  the file inside a namespace, e.g. Language/sk/Returns.php
     *
     * @return list<string>
     */
    private function ordered(array $files, string $path): array
    {
        $overrides = [];

        foreach (config(Texts::class)->overrides as $namespace) {
            foreach (service('autoloader')->getNamespace($namespace) as $directory) {
                $file = realpath($directory . $path);

                if ($file !== false && ! in_array($file, $overrides, true)) {
                    $overrides[] = $file;
                }
            }
        }

        if ($overrides === []) {
            return $files;
        }

        $first = [];
        $app   = [];

        foreach ($files as $file) {
            $resolved = realpath($file);

            if (in_array($resolved !== false ? $resolved : $file, $overrides, true)) {
                continue;
            }

            if (str_starts_with($file, APPPATH)) {
                $app[] = $file;
            } else {
                $first[] = $file;
            }
        }

        return [...$first, ...$overrides, ...$app];
    }
}
