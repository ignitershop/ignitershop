<?php

declare(strict_types=1);

namespace IgniterShop\Media\Models;

use CodeIgniter\Model;
use IgniterShop\Media\Entities\Media;

/**
 * Write files through MediaService, which owns them on disk.
 */
class MediaModel extends Model
{
    protected $table           = 'media';
    protected $primaryKey      = 'id';
    protected $returnType      = Media::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['public_id', 'source', 'source_id', 'title', 'original_name', 'file_key', 'mime', 'size', 'is_public', 'position', 'uploaded_by'];
    protected $validationRules = [
        'id'            => 'permit_empty|is_natural_no_zero',
        'public_id'     => 'required|regex_match[/^[0-9A-HJKMNP-TV-Z]{26}$/]',
        'source'        => 'required|max_length[50]|regex_match[/^[a-z][a-z0-9_.-]*$/]',
        'source_id'     => 'required|is_natural_no_zero',
        'title'         => ['label' => 'Media.fields.title', 'rules' => 'permit_empty|max_length[255]'],
        'original_name' => 'required|max_length[255]',
        'file_key'      => 'required|max_length[255]',
        'mime'          => 'required|max_length[127]',
        'size'          => 'permit_empty|is_natural',
        'is_public'     => 'permit_empty|in_list[0,1]',
        'position'      => 'permit_empty|integer',
        'uploaded_by'   => 'permit_empty|is_natural_no_zero',
    ];

    /**
     * Files of one owner in display order.
     *
     * @return list<Media>
     */
    public function ofSource(string $source, int $sourceId, bool $publicOnly = false): array
    {
        $builder = $this->where('source', $source)->where('source_id', $sourceId);

        if ($publicOnly) {
            $builder->where('is_public', 1);
        }

        return $builder->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
    }

    public function findByPublicId(string $publicId): ?Media
    {
        if (preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $publicId) !== 1) {
            return null;
        }

        $media = $this->where('public_id', $publicId)->first();

        return $media instanceof Media ? $media : null;
    }
}
