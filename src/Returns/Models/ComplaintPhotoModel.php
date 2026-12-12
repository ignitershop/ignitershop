<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Models;

use CodeIgniter\Model;
use IgniterShop\Returns\Entities\ComplaintPhoto;

/**
 * Photos are written by ComplaintService, which owns the files.
 */
class ComplaintPhotoModel extends Model
{
    protected $table         = 'complaint_photos';
    protected $primaryKey    = 'id';
    protected $returnType    = ComplaintPhoto::class;
    protected $useTimestamps = true;
    protected $allowedFields = ['complaint_id', 'path', 'position'];

    /**
     * Whether the migration that creates the table has run. Code deployed
     * a moment before it must still answer, not fail.
     */
    public function isAvailable(): bool
    {
        return $this->db->tableExists($this->table);
    }

    /**
     * The photos of a complaint in the order they were added. A complaint
     * without a row but with a legacy `photo_path` (submitted by the old
     * code between the deploy and the migration, or while the table is
     * missing) gets that one photo as an entry with id 0.
     *
     * @return list<ComplaintPhoto>
     */
    public function forComplaint(int $complaintId, ?string $legacyPath = null): array
    {
        $photos = [];

        if ($this->isAvailable()) {
            /** @var list<ComplaintPhoto> $photos */
            $photos = $this->where('complaint_id', $complaintId)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
        }

        if ($photos === [] && $legacyPath !== null && $legacyPath !== '') {
            return [new ComplaintPhoto(['id' => 0, 'complaint_id' => $complaintId, 'path' => $legacyPath, 'position' => 0])];
        }

        return $photos;
    }
}
