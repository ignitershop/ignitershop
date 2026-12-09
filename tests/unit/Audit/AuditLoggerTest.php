<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Orders\Enums\Status;

/**
 * @internal
 */
final class AuditLoggerTest extends CIUnitTestCase
{
    public function testDiffKeepsOnlyChangedFields(): void
    {
        $changes = AuditLogger::diff(
            ['name' => 'A', 'price_gross' => '2490', 'note' => null, 'status' => 'pending'],
            ['name' => 'A', 'price_gross' => 1990, 'note' => '', 'status' => Status::Processing],
        );

        $this->assertSame([
            'price_gross' => ['from' => '2490', 'to' => 1990],
            'status'      => ['from' => 'pending', 'to' => 'processing'],
        ], $changes);
    }

    public function testSecretFieldsAreRedacted(): void
    {
        $changes = AuditLogger::diff(
            ['password_hash' => 'a', 'secret' => 'b', 'remember_token' => 'c', 'api_key' => 'd', 'iban' => 'x'],
            ['password_hash' => 'A', 'secret' => 'B', 'remember_token' => 'C', 'api_key' => 'D', 'iban' => 'y'],
        );

        foreach (['password_hash', 'secret', 'remember_token', 'api_key'] as $field) {
            $this->assertSame(['from' => AuditLogger::REDACTED, 'to' => AuditLogger::REDACTED], $changes[$field]);
        }

        $this->assertSame(['from' => 'x', 'to' => 'y'], $changes['iban']);
    }

    public function testLongValuesAreShortened(): void
    {
        $changes = AuditLogger::diff([], ['body' => str_repeat('a', 2000)]);

        $this->assertSame(AuditLogger::MAX_VALUE_LENGTH + 1, mb_strlen((string) $changes['body']['to']));
    }
}
