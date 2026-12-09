<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Events\Events;
use CodeIgniter\Model;

/**
 * Fires a catalog event with the owner's id after every insert, update and
 * delete through the model, e.g. `catalog.productChanged` with the product
 * id when a product, one of its variants, translations or images changes.
 * Listeners (the search index) learn about every change without each
 * controller and service having to remember it.
 *
 * Call initChangeEvents() from the model's initialize():
 *
 *     $this->initChangeEvents('catalog.productChanged');               // products
 *     $this->initChangeEvents('catalog.productChanged', 'product_id'); // its variants
 *
 * Like Auditable, only writes with ids are seen; a bare where()->update()
 * or a query builder write fires nothing.
 *
 * @phpstan-require-extends Model
 */
trait SignalsChanges
{
    private string $changeEvent     = '';
    private ?string $changeOwnerKey = null;

    /**
     * Owners of the rows about to be updated or deleted.
     *
     * @var list<int>
     */
    private array $changeOwners = [];

    /**
     * @param string      $event    event name, e.g. `catalog.productChanged`
     * @param string|null $ownerKey column holding the owner's id; null when the row is the owner
     */
    protected function initChangeEvents(string $event, ?string $ownerKey = null): void
    {
        $this->changeEvent    = $event;
        $this->changeOwnerKey = $ownerKey;

        $this->afterInsert[]  = 'signalAfterInsert';
        $this->beforeUpdate[] = 'signalRememberOwners';
        $this->afterUpdate[]  = 'signalAfterWrite';
        $this->beforeDelete[] = 'signalRememberOwners';
        $this->afterDelete[]  = 'signalAfterWrite';
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function signalAfterInsert(array $eventData): array
    {
        if (($eventData['result'] ?? false) !== false) {
            $data = (array) ($eventData['data'] ?? []);

            $this->signal([(int) ($this->changeOwnerKey === null ? $eventData['id'] : ($data[$this->changeOwnerKey] ?? 0))]);
        }

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function signalRememberOwners(array $eventData): array
    {
        $ids = array_values(array_map(intval(...), (array) ($eventData['id'] ?? [])));

        if ($ids === [] || $this->changeOwnerKey === null) {
            $this->changeOwners = $ids;

            return $eventData;
        }

        $this->changeOwners = array_map(intval(...), array_column(
            $this->db->table($this->table)->select($this->changeOwnerKey)->whereIn($this->primaryKey, $ids)->get()->getResultArray(),
            $this->changeOwnerKey,
        ));

        return $eventData;
    }

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    protected function signalAfterWrite(array $eventData): array
    {
        $owners             = $this->changeOwners;
        $this->changeOwners = [];

        if (($eventData['result'] ?? false) === false) {
            return $eventData;
        }

        $data = (array) ($eventData['data'] ?? []);

        // A row moved to another owner changes both.
        if ($this->changeOwnerKey !== null && isset($data[$this->changeOwnerKey])) {
            $owners[] = (int) $data[$this->changeOwnerKey];
        }

        $this->signal($owners);

        return $eventData;
    }

    /**
     * @param list<int> $ownerIds
     */
    private function signal(array $ownerIds): void
    {
        foreach (array_unique($ownerIds) as $ownerId) {
            if ($ownerId > 0) {
                Events::trigger($this->changeEvent, $ownerId);
            }
        }
    }
}
