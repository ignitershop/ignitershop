<?php

declare(strict_types=1);

use IgniterShop\Media\Libraries\MediaTypes;

if (! function_exists('media_icon')) {
    /**
     * The inline Tabler icon of a file type (MediaTypes::icon()), e.g.
     * `file-type-pdf` for a PDF; a plain file icon when there is none.
     * Load with helper('media').
     */
    function media_icon(string $mime, string $class = ''): string
    {
        $svg = icon(MediaTypes::icon($mime), $class);

        return $svg === '' ? icon('file', $class) : $svg;
    }
}

if (! function_exists('media_size')) {
    /**
     * A file size for people, in the current locale: "1,2 MB".
     */
    function media_size(int $bytes): string
    {
        return MediaTypes::formatSize($bytes);
    }
}
