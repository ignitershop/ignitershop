<?php

declare(strict_types=1);

namespace Tests\Unit\Returns;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Returns\Enums\ComplaintStatus;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class StatusBadgeTest extends CIUnitTestCase
{
    #[DataProvider('provideBadgeColourPerStatus')]
    public function testBadgeColourPerStatus(ComplaintStatus|WithdrawalStatus $status, string $badge): void
    {
        $this->assertSame($badge, $status->badge());
    }

    /**
     * @return iterable<string, array{ComplaintStatus|WithdrawalStatus, string}>
     */
    public static function provideBadgeColourPerStatus(): iterable
    {
        yield 'withdrawal received' => [WithdrawalStatus::Received, 'bg-yellow-lt'];

        yield 'withdrawal goods received' => [WithdrawalStatus::GoodsReceived, 'bg-blue-lt'];

        yield 'withdrawal refunded' => [WithdrawalStatus::Refunded, 'bg-green-lt'];

        yield 'withdrawal rejected' => [WithdrawalStatus::Rejected, 'bg-red-lt'];

        yield 'complaint received' => [ComplaintStatus::Received, 'bg-yellow-lt'];

        yield 'complaint in progress' => [ComplaintStatus::InProgress, 'bg-blue-lt'];

        yield 'complaint resolved' => [ComplaintStatus::Resolved, 'bg-green-lt'];

        yield 'complaint rejected' => [ComplaintStatus::Rejected, 'bg-red-lt'];
    }
}
