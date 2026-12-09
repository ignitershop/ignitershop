<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class StatusTest extends CIUnitTestCase
{
    #[DataProvider('provideTransitions')]
    public function testTransitions(Status $from, Status $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canChangeTo($to));
    }

    /**
     * @return iterable<string, array{Status, Status, bool}>
     */
    public static function provideTransitions(): iterable
    {
        yield 'pending to processing' => [Status::Pending, Status::Processing, true];

        yield 'processing to shipped' => [Status::Processing, Status::Shipped, true];

        yield 'shipped to completed' => [Status::Shipped, Status::Completed, true];

        yield 'pending to cancelled' => [Status::Pending, Status::Cancelled, true];

        yield 'processing to cancelled' => [Status::Processing, Status::Cancelled, true];

        yield 'shipped to cancelled' => [Status::Shipped, Status::Cancelled, true];

        yield 'pending skips to shipped' => [Status::Pending, Status::Shipped, false];

        yield 'processing back to pending' => [Status::Processing, Status::Pending, false];

        yield 'completed to cancelled' => [Status::Completed, Status::Cancelled, false];

        yield 'cancelled to pending' => [Status::Cancelled, Status::Pending, false];

        yield 'pending to pending' => [Status::Pending, Status::Pending, false];
    }

    public function testFinalStatuses(): void
    {
        $final = array_values(array_filter(Status::cases(), static fn (Status $status): bool => $status->isFinal()));

        $this->assertSame([Status::Completed, Status::Cancelled], $final);
        $this->assertSame([], Status::Completed->next());
    }

    public function testLabelsExistInBothLanguages(): void
    {
        foreach (['sk', 'en'] as $locale) {
            foreach (Status::cases() as $status) {
                $this->assertNotSame('Orders.status.' . $status->value, $status->label($locale));
            }

            foreach (PaymentStatus::cases() as $status) {
                $this->assertNotSame('Orders.paymentStatus.' . $status->value, $status->label($locale));
            }
        }
    }

    public function testOrderPaymentStatuses(): void
    {
        $this->assertSame(['pending', 'paid', 'refunded', 'failed'], array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::forOrder()));
    }

    #[DataProvider('provideBadgeColourPerStatus')]
    public function testBadgeColourPerStatus(PaymentStatus|Status $status, string $badge): void
    {
        $this->assertSame($badge, $status->badge());
    }

    /**
     * @return iterable<string, array{PaymentStatus|Status, string}>
     */
    public static function provideBadgeColourPerStatus(): iterable
    {
        yield 'pending order waits' => [Status::Pending, 'bg-yellow-lt'];

        yield 'processing order' => [Status::Processing, 'bg-blue-lt'];

        yield 'shipped order' => [Status::Shipped, 'bg-azure-lt'];

        yield 'completed order' => [Status::Completed, 'bg-green-lt'];

        yield 'cancelled order' => [Status::Cancelled, 'bg-secondary-lt'];

        yield 'payment pending' => [PaymentStatus::Pending, 'bg-yellow-lt'];

        yield 'payment authorized' => [PaymentStatus::Authorized, 'bg-blue-lt'];

        yield 'payment paid' => [PaymentStatus::Paid, 'bg-green-lt'];

        yield 'payment failed' => [PaymentStatus::Failed, 'bg-red-lt'];

        yield 'payment cancelled' => [PaymentStatus::Cancelled, 'bg-secondary-lt'];

        yield 'payment refunded' => [PaymentStatus::Refunded, 'bg-secondary-lt'];
    }
}
