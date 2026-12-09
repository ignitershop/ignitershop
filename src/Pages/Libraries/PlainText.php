<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Libraries;

/**
 * Page bodies are plain text: a blank line starts a new paragraph and a
 * single line break stays a line break. Everything is escaped, so a body
 * can never inject markup.
 *
 * Markdown would need a parser (league/commonmark) that is not installed.
 * Plain text keeps the stored bodies valid Markdown paragraphs, so they
 * can be rendered as Markdown later without a migration.
 *
 * @internal
 */
final class PlainText
{
    public static function toHtml(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim((string) $text));

        if ($text === '') {
            return '';
        }

        $paragraphs = preg_split('/\n[ \t]*\n+/', $text);
        $html       = [];

        foreach ($paragraphs === false ? [$text] : $paragraphs as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $html[] = '<p>' . nl2br(esc($paragraph), false) . '</p>';
        }

        return implode("\n", $html);
    }
}
