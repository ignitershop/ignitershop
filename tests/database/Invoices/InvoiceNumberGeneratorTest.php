<?php

declare(strict_types=1);

namespace Tests\Database\Invoices;

use CodeIgniter\I18n\Time;
use IgniterShop\Invoices\Config\Invoices;
use IgniterShop\Invoices\Enums\InvoiceType;
use IgniterShop\Invoices\Services\InvoiceNumberGenerator;
use IgniterShop\Orders\Services\OrderNumberGenerator;
use IgniterShop\Testing\DatabaseTestCase;
use LogicException;
use RuntimeException;

/**
 * @internal
 */
final class InvoiceNumberGeneratorTest extends DatabaseTestCase
{
    protected array $testsWithoutTransaction = [
        'testRefusesToRunOutsideATransaction',
        'testARolledBackIssueGivesItsNumberBack',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Numbers in the form the assertions spell out, with or without a country pack
        config(Invoices::class)->numberPrefixes = ['invoice' => 'F', 'credit_note' => 'D'];
    }

    public function testSeriesPerTypeAndYearSeparateFromOrders(): void
    {
        $generator = new InvoiceNumberGenerator();
        $at        = Time::parse('2026-05-05 10:00:00');

        $this->assertSame('2026000001', (new OrderNumberGenerator())->next($at));
        $this->assertSame('F2026000001', $generator->next(InvoiceType::Invoice, $at));
        $this->assertSame('F2026000002', $generator->next(InvoiceType::Invoice, $at));
        $this->assertSame('D2026000001', $generator->next(InvoiceType::CreditNote, $at));
        $this->assertSame('F2027000001', $generator->next(InvoiceType::Invoice, Time::parse('2027-01-01 00:00:00')));
        $this->assertSame('2026000002', (new OrderNumberGenerator())->next($at));

        $this->seeInDatabase('sequences', ['name' => 'invoices', 'year' => 2026, 'last_value' => 2]);
        $this->seeInDatabase('sequences', ['name' => 'credit_notes', 'year' => 2026, 'last_value' => 1]);
        $this->seeInDatabase('sequences', ['name' => 'orders', 'year' => 2026, 'last_value' => 2]);
    }

    public function testRefusesToRunOutsideATransaction(): void
    {
        $this->expectException(LogicException::class);

        (new InvoiceNumberGenerator())->next(InvoiceType::Invoice);
    }

    public function testARolledBackIssueGivesItsNumberBack(): void
    {
        $db = db_connect();
        $at = Time::parse('2026-07-07 12:00:00');

        $db->transBegin();
        $this->assertSame('F2026000001', (new InvoiceNumberGenerator($db))->next(InvoiceType::Invoice, $at));
        $db->transCommit();

        try {
            $db->transBegin();
            $this->assertSame('F2026000002', (new InvoiceNumberGenerator($db))->next(InvoiceType::Invoice, $at));

            throw new RuntimeException('The issue failed.');
        } catch (RuntimeException) {
            $db->transRollback();
        }

        $db->transBegin();
        $this->assertSame('F2026000002', (new InvoiceNumberGenerator($db))->next(InvoiceType::Invoice, $at));
        $db->transCommit();
    }

    public function testFormat(): void
    {
        $this->assertSame('F2026000042', InvoiceNumberGenerator::format('F', 2026, 42));
        $this->assertSame('2026000042', InvoiceNumberGenerator::format('', 2026, 42));
    }
}
