<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Models;

use CodeIgniter\Model;
use IgniterShop\Audit\Services\AuditLogger;

/**
 * Writes an audit log entry for each insert, update and delete a signed-in
 * user makes through the model. Writes without a user (seeders, commands,
 * the queue worker) are not logged.
 *
 * Call initAuditable() from the model's initialize():
 *
 *     $this->initAuditable('product');                         // products
 *     $this->initAuditable('product', 'product_id', 'locale'); // its translations
 *
 * With an owner key, rows are logged against their owner (a translation
 * against its product, as `product.updated` with fields like `name (sk)`),
 * so the owner's history is in one place.
 *
 * Only writes through the model with ids are logged; a bare
 * where()->update() or a query builder write is not.
 *
 * @phpstan-require-extends Model
 */
trait Auditable
{
    private string $auditSubject    = '';
    private ?string $auditOwnerKey  = null;
    private ?string $auditPrefixKey = null;

    /**
     * Rows as they were before the update or delete, by id.
     *
     * @var array<int|string, array<string, mixed>>
     */
    private array $auditBefore = [];

    /**
     * @param string      $subject   subject type in the log, e.g. `product`
     * @param string|null $ownerKey  column holding the owner's id, to log against the owner
     * @param string|null $prefixKey column added to field names, e.g. `locale` gives `name (sk)`
     */
    protected function initAuditable(string $subject, ?string $ownerKey = null, ?string $prefixKey = null): void
    {
        $this->auditSubject   = $subject;
        $this->auditOwnerKey  = $ownerKey;
        $this->auditPrefixKey = $prefixKey;

        $this->afterInsert[]  = 'auditAfterInsert';
        $this->beforeUpdate[] = 'auditRememberBefore';
        $this->afterUpdate[]  = 'auditAfterUpdate';
        $this->beforeDelete[] = 'auditRememberBefore';
        $this->afterDelete[]  = 'auditAfterDelete';
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function auditAfterInsert(array $eventData): array
    {
        if (($eventData['result'] ?? false) === false || AuditLogger::currentUserId() === null) {
            return $eventData;
        }

        $data = (array) ($eventData['data'] ?? []);

        if ($this->auditOwnerKey === null) {
            $this->auditWrite('created', (int) $eventData['id'], AuditLogger::diff([], $this->auditFields($data)));
        } else {
            $this->auditWrite('updated', (int) ($data[$this->auditOwnerKey] ?? 0), $this->auditPrefixed(AuditLogger::diff([], $this->auditFields($data)), $data));
        }

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function auditRememberBefore(array $eventData): array
    {
        $this->auditBefore = [];
        $ids               = $eventData['id'] ?? null;

        if ($ids === null || $ids === [] || AuditLogger::currentUserId() === null) {
            return $eventData;
        }

        // A fresh builder: the model's own may hold the pending write.
        $rows = $this->db->table($this->table)->whereIn($this->primaryKey, (array) $ids)->get()->getResultArray();

        foreach ($rows as $row) {
            $this->auditBefore[$row[$this->primaryKey]] = $row;
        }

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function auditAfterUpdate(array $eventData): array
    {
        if (($eventData['result'] ?? false) !== false) {
            $data = $this->auditFields((array) ($eventData['data'] ?? []));

            foreach ($this->auditBefore as $id => $before) {
                $changes = AuditLogger::diff($before, $data);

                if ($this->auditOwnerKey === null) {
                    $this->auditWrite('updated', (int) $id, $changes);
                } else {
                    $this->auditWrite('updated', (int) ($before[$this->auditOwnerKey] ?? 0), $this->auditPrefixed($changes, $before));
                }
            }
        }

        $this->auditBefore = [];

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function auditAfterDelete(array $eventData): array
    {
        if (($eventData['result'] ?? false) !== false) {
            foreach ($this->auditBefore as $id => $before) {
                if ($this->auditOwnerKey === null) {
                    $this->auditWrite('deleted', (int) $id, []);
                } else {
                    $removed = array_fill_keys(array_keys($this->auditFields($before)), null);
                    $this->auditWrite('updated', (int) ($before[$this->auditOwnerKey] ?? 0), $this->auditPrefixed(AuditLogger::diff($before, $removed), $before));
                }
            }
        }

        $this->auditBefore = [];

        return $eventData;
    }

    /**
     * @param array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}> $changes
     */
    private function auditWrite(string $verb, int $subjectId, array $changes): void
    {
        if ($verb === 'updated' && $changes === []) {
            return;
        }

        (new AuditLogger())->log($this->auditSubject . '.' . $verb, $this->auditSubject, $subjectId > 0 ? $subjectId : null, $changes);
    }

    /**
     * The row's own fields: no id, owner, prefix or timestamps.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function auditFields(array $row): array
    {
        $skip = array_filter([
            $this->primaryKey,
            $this->auditOwnerKey,
            $this->auditPrefixKey,
            $this->createdField,
            $this->updatedField,
            $this->deletedField,
        ], static fn (?string $field): bool => $field !== null && $field !== '');

        return array_diff_key($row, array_flip($skip));
    }

    /**
     * @param array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}> $changes
     * @param array<string, mixed>                                                                   $row
     *
     * @return array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}>
     */
    private function auditPrefixed(array $changes, array $row): array
    {
        if ($this->auditPrefixKey === null || ! isset($row[$this->auditPrefixKey])) {
            return $changes;
        }

        $prefixed = [];

        foreach ($changes as $field => $change) {
            $prefixed[$field . ' (' . $row[$this->auditPrefixKey] . ')'] = $change;
        }

        return $prefixed;
    }
}
