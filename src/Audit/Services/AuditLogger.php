<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Services;

use BackedEnum;
use CodeIgniter\HTTP\IncomingRequest;
use DateTimeInterface;
use IgniterShop\Audit\Models\AuditLogModel;
use Stringable;
use Throwable;

/**
 * Writes the audit log.
 *
 * Changes are stored as {field: {from, to}} with only the fields that
 * really changed. Values of secret-looking fields (passwords, tokens,
 * hashes, keys) are replaced by REDACTED, long values are shortened.
 *
 * Writing never breaks the action being logged: a failed write is logged
 * as critical and the request goes on.
 *
 * Public API (docs/public-api.md): a package logs a change it stores
 * outside the platform's audited models with log() and diff(), as
 * `<subject>.<verb>` against the platform's subject types (`product`, …),
 * so the change shows in that subject's history.
 */
readonly class AuditLogger
{
    public const string REDACTED = '[redacted]';

    /**
     * Stands in for personal data, which the log never keeps: a customer
     * can be anonymised, the log cannot (entries are only ever added).
     */
    public const string PERSONAL_DATA = '[personal data]';

    /**
     * Longer values (a page body) are cut to this many characters.
     */
    public const int MAX_VALUE_LENGTH = 500;

    /**
     * Field names whose values never reach the log.
     */
    private const string SECRET_FIELD = '/pass(word|wd|phrase)?|secret|token|hash|api_?key|private_?key|salt|otp|remember|2fa/i';

    private AuditLogModel $logs;

    public function __construct(?AuditLogModel $logs = null)
    {
        $this->logs = $logs ?? model(AuditLogModel::class, false);
    }

    /**
     * @param array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}> $changes from diff()
     * @param int|null                                                                               $userId  who did it; null for the signed-in user (or the system)
     */
    public function log(string $action, ?string $subjectType = null, ?int $subjectId = null, array $changes = [], ?int $userId = null): void
    {
        $this->write($action, $subjectType, $subjectId, $changes, $userId ?? self::currentUserId());
    }

    /**
     * An entry without a user, even when someone is signed in: for an
     * action whose user no longer exists, like a customer deleting their
     * own account (user_id references the users table).
     *
     * @param array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}> $changes from diff()
     */
    public function logWithoutUser(string $action, ?string $subjectType = null, ?int $subjectId = null, array $changes = []): void
    {
        $this->write($action, $subjectType, $subjectId, $changes, null);
    }

    /**
     * The fields of $after whose value differs from $before, as
     * {field: {from, to}}. Fields only in $before are not compared. null
     * and an empty string count as the same.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $from = self::scalar($before[$field] ?? null);
            $to   = self::scalar($value);

            if ((string) $from === (string) $to) {
                continue;
            }

            $changes[(string) $field] = ['from' => $from, 'to' => $to];
        }

        return self::redact($changes);
    }

    /**
     * Replaces the values of secret-looking fields and shortens long ones.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     *
     * @return array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}>
     */
    public static function redact(array $changes): array
    {
        $clean = [];

        foreach ($changes as $field => $change) {
            if (self::isSecret((string) $field)) {
                $clean[$field] = ['from' => self::REDACTED, 'to' => self::REDACTED];

                continue;
            }

            $clean[$field] = [
                'from' => self::shorten(self::scalar($change['from'])),
                'to'   => self::shorten(self::scalar($change['to'])),
            ];
        }

        return $clean;
    }

    /**
     * The changed fields with their values replaced by PERSONAL_DATA: who
     * changed which field and when, but not the values themselves.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     *
     * @return array<string, array{from: string, to: string}>
     */
    public static function withoutValues(array $changes): array
    {
        return array_map(static fn (): array => ['from' => self::PERSONAL_DATA, 'to' => self::PERSONAL_DATA], $changes);
    }

    public static function isSecret(string $field): bool
    {
        return preg_match(self::SECRET_FIELD, $field) === 1;
    }

    /**
     * The signed-in user, or null. Commands and queue workers have none.
     */
    public static function currentUserId(): ?int
    {
        if (is_cli() && ENVIRONMENT !== 'testing') {
            return null;
        }

        $id = auth()->id();

        return $id === null ? null : (int) $id;
    }

    /**
     * @param array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}> $changes
     */
    private function write(string $action, ?string $subjectType, ?int $subjectId, array $changes, ?int $userId): void
    {
        $request = service('request');

        try {
            $this->logs->insert([
                'user_id'      => $userId,
                'action'       => $action,
                'subject_type' => $subjectType,
                'subject_id'   => $subjectId,
                'changes'      => $changes === [] ? null : json_encode(self::redact($changes), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'ip_address'   => $request instanceof IncomingRequest ? $request->getIPAddress() : null,
                'user_agent'   => $request instanceof IncomingRequest ? mb_substr((string) $request->getUserAgent(), 0, 255) : null,
            ]);
        } catch (Throwable $e) {
            log_message('critical', 'Audit log entry {action} could not be written: {error}', [
                'action' => $action,
                'error'  => $e->getMessage(),
            ]);
        }
    }

    private static function scalar(mixed $value): bool|float|int|string|null
    {
        return match (true) {
            $value === null, is_scalar($value)  => $value,
            $value instanceof BackedEnum        => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof Stringable        => (string) $value,
            default                             => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    private static function shorten(bool|float|int|string|null $value): bool|float|int|string|null
    {
        if (is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            return mb_substr($value, 0, self::MAX_VALUE_LENGTH) . '…';
        }

        return $value;
    }
}
