<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Commands;

/**
 * spark changes the working directory to public/, so a relative path typed
 * in the project root would be looked up there. The catalog commands read
 * it from the project root (ROOTPATH) instead; an absolute path stays as it is.
 *
 * @internal
 */
trait ResolvesPath
{
    private function resolvePath(string $path): string
    {
        if ($path === '' || str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1) {
            return $path;
        }

        return rtrim(ROOTPATH, '/\\') . '/' . $path;
    }
}
