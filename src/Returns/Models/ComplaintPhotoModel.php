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
     * @return list<ComplaintPhoto> in the order they were added
     */
    public function forComplaint(int $complaintId): array
    {
        /** @var list<ComplaintPhoto> $photos */
        $photos = $this->where('complaint_id', $complaintId)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();

        return $photos;
    }
}
