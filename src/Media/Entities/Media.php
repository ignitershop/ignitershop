<?php

declare(strict_types=1);

namespace IgniterShop\Media\Entities;

use CodeIgniter\Entity\Entity;
use IgniterShop\Media\Libraries\FileName;
use IgniterShop\Media\Libraries\MediaTypes;

/**
 * A stored file and what it belongs to (`source`, `source_id`).
 *
 * @property string      $file_key
 * @property int|null    $id
 * @property bool        $is_public
 * @property string      $mime
 * @property string      $original_name
 * @property int         $position
 * @property string      $public_id
 * @property int         $size
 * @property string      $source
 * @property int         $source_id
 * @property string|null $title
 * @property int|null    $uploaded_by
 */
class Media extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'            => '?int',
        'public_id'     => 'string',
        'source'        => 'string',
        'source_id'     => 'int',
        'title'         => '?string',
        'original_name' => 'string',
        'file_key'      => 'string',
        'mime'          => 'string',
        'size'          => 'int',
        'is_public'     => 'bool',
        'position'      => 'int',
        'uploaded_by'   => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    /**
     * The title, or the file name when it has none.
     */
    public function label(): string
    {
        return $this->title === null || $this->title === '' ? $this->original_name : $this->title;
    }

    /**
     * How it is previewed: image, pdf, video, audio or file.
     */
    public function kind(): string
    {
        return MediaTypes::kind($this->mime);
    }

    public function icon(): string
    {
        return MediaTypes::icon($this->mime);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->file_key, PATHINFO_EXTENSION));
    }

    /**
     * The address anyone can open, for a public file. Its last segment is
     * the file name, so a saved file keeps it.
     */
    public function publicUrl(bool $download = false): string
    {
        return url_to('media-file', $this->public_id, FileName::slug($this->original_name)) . ($download ? '?download=1' : '');
    }

    /**
     * The staff-only address, for previews in the admin.
     */
    public function adminUrl(bool $download = false): string
    {
        return url_to('admin-media-file', $this->public_id) . ($download ? '?download=1' : '');
    }
}
