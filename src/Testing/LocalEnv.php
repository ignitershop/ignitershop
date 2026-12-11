<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

/**
 * Drops the settings a developer keeps in .env for local work, so tests
 * start from the defaults of the config classes. DotEnv refills an empty
 * variable, so phpunit.xml cannot blank them.
 */
final class LocalEnv
{
    /**
     * A setting from the environment in its dotted name or its underscore
     * form (`database.tests.DBDriver`, `database_tests_DBDriver`). Composer
     * scripts drop variables with a dot in their name, and CodeIgniter's
     * config classes read either form, so the bootstrap's own checks do too.
     */
    public static function get(string $name): ?string
    {
        foreach ([$name, str_replace('.', '_', $name)] as $key) {
            $value = env($key);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Forgets every variable whose name starts with one of the prefixes
     * and a dot (`kros` drops `kros.apiToken`), case-insensitively.
     */
    public static function forget(string ...$prefixes): void
    {
        if ($prefixes === []) {
            return;
        }

        $pattern = '/^(' . implode('|', array_map(static fn (string $prefix): string => preg_quote($prefix, '/'), $prefixes)) . ')\./i';

        foreach ([...array_keys($_ENV), ...array_keys($_SERVER)] as $key) {
            if (is_string($key) && preg_match($pattern, $key) === 1) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            }
        }
    }
}
