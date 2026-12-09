<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * shipments: the parcel of an order with any carrier (one per order):
 * the carrier's id, tracking, what was sent (COD, value, weight) and the
 * last known status, normalised (IgniterShop\Shipping\Enums\ShipmentStatus)
 * and as the carrier sent it.
 *
 * @internal
 */
final class CreateShipmentsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'carrier'              => ['type' => 'VARCHAR', 'constraint' => 32, 'comment' => 'CarrierInterface::code()'],
            'shipping_method_code' => ['type' => 'VARCHAR', 'constraint' => 64],
            'carrier_shipment_id'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'comment' => "the carrier's id, null without an API"],
            'tracking_number'      => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'tracking_url'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'created'],
            'raw_status_code'      => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'raw_status_text'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status_at'            => ['type' => 'DATETIME', 'null' => true],
            'is_final'             => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'synced_at'            => ['type' => 'DATETIME', 'null' => true],
            'cod_gross'            => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'comment' => 'minor units the carrier collects'],
            'value_gross'          => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'weight_g'             => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'label_available'      => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'label_printed_at'     => ['type' => 'DATETIME', 'null' => true],
            'meta'                 => ['type' => 'JSON', 'null' => true, 'comment' => 'carrier specific values'],
            'created_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('order_id');
        $this->forge->addUniqueKey(['carrier', 'carrier_shipment_id']);
        $this->forge->addKey(['is_final', 'created_at']);
        $this->forge->addKey(['carrier', 'status']);
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('created_by', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('shipments');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('shipments', true);
    }
}
