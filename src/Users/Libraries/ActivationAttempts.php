<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * The tries on a user's account activation code, in the database (table
 * auth_activation_attempts, one row per user), so they hold across
 * sessions, servers and a cleared cache. A try is taken by one
 * conditional UPDATE before the code is checked, so two requests at once
 * cannot both get the last one.
 *
 * @internal
 */
final readonly class ActivationAttempts
{
    public const string TABLE = 'auth_activation_attempts';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect(config('Auth')->DBGroup);
    }

    /**
     * Takes a try. Returns the tries used so far, this one included, or
     * null when there were none left.
     */
    public function take(int $userId, int $max): ?int
    {
        $this->db->table(self::TABLE)->ignore(true)->insert(['user_id' => $userId, 'attempts' => 0]);

        $this->db->query(
            'UPDATE ' . $this->db->escapeIdentifiers($this->db->prefixTable(self::TABLE))
            . ' SET attempts = attempts + 1 WHERE user_id = ? AND attempts < ?',
            [$userId, max(1, $max)],
        );

        if ($this->db->affectedRows() !== 1) {
            return null;
        }

        return $this->used($userId);
    }

    /**
     * The tries used so far.
     */
    public function used(int $userId): int
    {
        $row = $this->db->table(self::TABLE)->select('attempts')->where('user_id', $userId)->get()->getRowArray();

        return (int) ($row['attempts'] ?? 0);
    }

    /**
     * A new code was mailed, or the right one entered: the tries start over.
     */
    public function reset(int $userId): void
    {
        $this->db->table(self::TABLE)->where('user_id', $userId)->delete();
    }
}
