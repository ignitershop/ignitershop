<?php

declare(strict_types=1);

namespace IgniterShop\Media\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Media\Contracts\FileStoreInterface;
use IgniterShop\Media\Contracts\MediaSourceInterface;
use IgniterShop\Media\Libraries\LocalFileStore;

/**
 * Stored files: where they go, what is accepted and who owns them.
 *
 * `.env` overrides use the `media.` prefix, e.g.
 *
 *     media.maxBytes = 52428800
 *     media.allowed  = pdf,jpg,png,txt
 *     media.path     = /srv/shop-files/
 */
class Media extends BaseConfig
{
    /**
     * Where the files are kept: a FileStoreInterface class.
     *
     * @var class-string<FileStoreInterface>
     */
    public string $store = LocalFileStore::class;

    /**
     * Root of the local store, outside the web root. Files are only ever
     * served through the app, with its access checks and headers.
     */
    public string $path = WRITEPATH . 'media-files/';

    /**
     * Largest accepted file, in bytes.
     */
    public int $maxBytes = 25 * 1024 * 1024;

    /**
     * Accepted extensions, comma-separated: a subset of $types.
     */
    public string $allowed = 'pdf,jpg,png,webp,gif,txt,csv,doc,docx,xls,xlsx,ppt,pptx,odt,ods,mp4,webm,mp3';

    /**
     * Every type the domain knows, by the MIME type read from the content
     * (finfo): the extension the stored file gets. A type missing here is
     * never accepted, whatever $allowed says. Never add HTML, SVG, XML or
     * scripts: a file is served from the shop's own origin.
     *
     * @var array<string, string>
     */
    public array $types = [
        'application/pdf'                                                           => 'pdf',
        'image/jpeg'                                                                => 'jpg',
        'image/png'                                                                 => 'png',
        'image/webp'                                                                => 'webp',
        'image/gif'                                                                 => 'gif',
        'text/plain'                                                                => 'txt',
        'text/csv'                                                                  => 'csv',
        'application/msword'                                                        => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'docx',
        'application/vnd.ms-excel'                                                  => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'xlsx',
        'application/vnd.ms-powerpoint'                                             => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text'                                   => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet'                            => 'ods',
        'video/mp4'                                                                 => 'mp4',
        'video/webm'                                                                => 'webm',
        'audio/mpeg'                                                                => 'mp3',
    ];

    /**
     * Owners of files, by the `source` stored with each file: a
     * MediaSourceInterface class that decides who may see and manage them.
     * Domains add theirs from their Registrar (`Media()` returning
     * `['sources' => ['product' => …]]`). A file of an unknown source is
     * served to nobody.
     *
     * @var array<string, class-string<MediaSourceInterface>>
     */
    public array $sources = [];

    /**
     * How long browsers and proxies may keep a public file, in seconds.
     */
    public int $publicMaxAge = 3600;
}
