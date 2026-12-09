<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

/**
 * Product parameters as the admin types them: one "Name: value" per line.
 * A line without a colon is a note of its own.
 *
 * @internal
 */
final class Specs
{
    /**
     * @return list<array{name: string, value: string}>
     */
    public static function parse(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $colon = mb_strpos($line, ':');

            $rows[] = $colon === false
                ? ['name' => '', 'value' => $line]
                : ['name' => trim(mb_substr($line, 0, $colon)), 'value' => trim(mb_substr($line, $colon + 1))];
        }

        return $rows;
    }

    /**
     * @param list<list<mixed>> $rows [name, value] pairs or {name, value}
     */
    public static function format(array $rows): string
    {
        $lines = [];

        foreach ($rows as $row) {
            $name  = trim((string) preg_replace('/[\s:]+/u', ' ', (string) ($row['name'] ?? $row[0] ?? '')));
            $value = trim((string) preg_replace('/\s+/u', ' ', (string) ($row['value'] ?? $row[1] ?? '')));

            if ($value !== '') {
                $lines[] = $name === '' ? $value : $name . ': ' . $value;
            }
        }

        return implode("\n", $lines);
    }
}
