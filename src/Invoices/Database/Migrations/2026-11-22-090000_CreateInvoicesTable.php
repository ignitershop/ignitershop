<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Invoices and credit notes. `data` is the full snapshot the documents
 * are rendered from; once issued, a row only ever gets its file paths and
 * e-invoice delivery state filled in (InvoiceModel refuses anything else).
 *
 * One invoice and one credit note per order: the unique key on
 * (order_id, type) backs the idempotent InvoiceService.
 *
 * @internal
 */
final class CreateInvoicesTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'number'                => ['type' => 'VARCHAR', 'constraint' => 20],
            'type'                  => ['type' => 'VARCHAR', 'constraint' => 16],
            'references_invoice_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'issued_at'             => ['type' => 'DATETIME'],
            'taxable_supply_date'   => ['type' => 'DATE'],
            'due_date'              => ['type' => 'DATE'],
            'total_gross'           => ['type' => 'INT', 'constraint' => 11, 'comment' => 'cents; negative on credit notes'],
            'data'                  => ['type' => 'JSON'],
            'pdf_path'              => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'xml_path'              => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'einvoice_required'     => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'einvoice_status'       => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'not_required'],
            'einvoice_reference'    => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'created_at'            => ['type' => 'DATETIME', 'null' => true],
            'updated_at'            => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('number');
        $this->forge->addUniqueKey(['order_id', 'type']);
        $this->forge->addKey('references_invoice_id');
        $this->forge->addKey('issued_at');
        $this->forge->addKey('einvoice_status');
        // Invoices are kept for the statutory period: an order with an
        // invoice can never be deleted, nor an invoice with a credit note.
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('references_invoice_id', 'invoices', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('invoices');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('invoices', true);
    }
}
