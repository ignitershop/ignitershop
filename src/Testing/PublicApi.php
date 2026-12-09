<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Finds the classes marked `@internal` in IgniterShop that a package's code
 * uses. PHPStan only reports internal use from outside the root namespace,
 * and every add-on shares `IgniterShop\`, so an add-on checks itself in its
 * own tests:
 *
 *     $this->assertSame([], PublicApi::violations(__DIR__ . '/../../src', 'IgniterShop\Acme\\'));
 *
 * Every class, interface, trait or enum named in the PHP files of the
 * directory (imports, fully qualified names and `::class`) outside the
 * package's own namespace is looked up; the ones whose docblock says
 * `@internal` are returned. See docs/public-api.md.
 */
final class PublicApi
{
    /**
     * @param string $directory    the package's source folder
     * @param string $ownNamespace the package's namespace prefix, which may use its own internals
     *
     * @return list<string> one line per use: `path:line Class`
     */
    public static function violations(string $directory, string $ownNamespace): array
    {
        $violations = [];
        $files      = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());

            foreach (PhpToken::tokenize($code) as $token) {
                if (! $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                    continue;
                }

                $name = ltrim($token->text, '\\');

                if (! str_starts_with($name, 'IgniterShop\\') || str_starts_with($name, $ownNamespace)) {
                    continue;
                }

                if (self::isInternal($name)) {
                    $violations[] = $file->getPathname() . ':' . $token->line . ' ' . $name;
                }
            }
        }

        sort($violations);

        return $violations;
    }

    private static function isInternal(string $name): bool
    {
        // A view name, not a class: autoloading it would include the view
        if (str_contains($name, '\\Views\\')) {
            return false;
        }

        if (! class_exists($name) && ! interface_exists($name) && ! trait_exists($name) && ! enum_exists($name)) {
            return false;
        }

        $doc = (new ReflectionClass($name))->getDocComment();

        return is_string($doc) && preg_match('/^\s*\*\s*@internal\b/m', $doc) === 1;
    }
}
