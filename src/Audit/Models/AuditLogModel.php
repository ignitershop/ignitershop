<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Entities\AuditLog;

/**
 * The audit log. Entries are only ever added; write them through
 * IgniterShop\Audit\Services\AuditLogger, which redacts secrets.
 */
class AuditLogModel extends Model
{
    protected $table         = 'audit_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = AuditLog::class;
    protected $useTimestamps = true;
    protected $updatedField  = '';
    protected $allowedFields = ['user_id', 'action', 'subject_type', 'subject_id', 'changes', 'ip_address', 'user_agent'];

    /**
     * One page of entries, newest first.
     *
     * @param array{user_id?: int|null, subject_type?: string, subject_id?: int|null, date_from?: string, date_to?: string} $filters dates as Y-m-d, both inclusive
     *
     * @return array{logs: list<AuditLog>, total: int}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        $builder = $this->builder();

        if (($filters['user_id'] ?? null) !== null) {
            $builder->where('user_id', $filters['user_id']);
        }

        if (($filters['subject_type'] ?? '') !== '') {
            $builder->where('subject_type', $filters['subject_type']);
        }

        if (($filters['subject_id'] ?? null) !== null) {
            $builder->where('subject_id', $filters['subject_id']);
        }

        if (($filters['date_from'] ?? '') !== '') {
            $builder->where('created_at >=', $filters['date_from'] . ' 00:00:00');
        }

        if (($filters['date_to'] ?? '') !== '') {
            $builder->where('created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        $total = $builder->countAllResults(false);
        $rows  = $builder->orderBy('id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'logs'  => array_map(static fn (array $row): AuditLog => (new AuditLog())->injectRawData($row), $rows),
            'total' => $total,
        ];
    }
}
