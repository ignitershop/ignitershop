<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Commands;

use CodeIgniter\CLI\CLI;

/**
 * spark changes the working directory to public/, so a relative path typed
 * in the project root would be looked up there. The catalog commands read
 * it from the project root (ROOTPATH) instead; an absolute path, a Windows
 * drive or UNC path and a stream wrapper URL stay as they are.
 *
 * @internal
 */
trait ResolvesPath
{
    /**
     * An option of the command: from the parameters CodeIgniter's command()
     * helper passes in, else from the command line. A flag without a value
     * is true, an absent option null.
     *
     * @param array<array-key, string|null> $params
     */
    private function option(array $params, string $name): bool|string|null
    {
        if (array_key_exists($name, $params)) {
            return $params[$name] ?? true;
        }

        return CLI::getOption($name);
    }

    private function resolvePath(string $path): string
    {
        if (
            $path === ''
            || str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1
            || preg_match('~^[a-z][a-z0-9+.-]*://~i', $path) === 1
        ) {
            return $path;
        }

        return rtrim(ROOTPATH, '/\\') . '/' . $path;
    }
}
