<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;

/**
 * Addresses that unsubscribed from cart reminders. Only the SHA-256 of the
 * normalised address is stored, never the address itself.
 *
 * @internal
 */
final readonly class ReminderOptouts
{
    /**
     * A SHA-256 hash in lowercase hex.
     */
    public const string HASH_PATTERN = '/^[0-9a-f]{64}$/';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * The hash of an address: trimmed and lowercased first, so "Jana@X.sk "
     * and "jana@x.sk" are the same person.
     */
    public static function hash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public function isOptedOut(string $email): bool
    {
        return $this->hasHash(self::hash($email));
    }

    public function hasHash(string $hash): bool
    {
        return $this->db->table('cart_reminder_optouts')->where('email_hash', $hash)->countAllResults() > 0;
    }

    /**
     * Records the opt-out of the address behind the hash; doing it again
     * changes nothing.
     */
    public function optOut(string $hash): void
    {
        if (preg_match(self::HASH_PATTERN, $hash) !== 1 || $this->hasHash($hash)) {
            return;
        }

        $now = Time::now()->toDateTimeString();

        $this->db->table('cart_reminder_optouts')->ignore(true)->insert([
            'email_hash' => $hash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
