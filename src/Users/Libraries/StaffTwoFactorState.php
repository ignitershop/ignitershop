<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;

/**
 * The counters of a staff member's e-mailed login code, in the database
 * (table auth_staff_2fa, one row per user), so they hold across sessions,
 * servers and a cleared cache:
 *
 * - the code last mailed and the tries on it;
 * - the wrong codes in all, kept until $window seconds after the last one;
 * - the code mails sent, for a cooldown and a daily cap.
 *
 * Every counter is raised by one conditional UPDATE before the value is
 * used, so two requests at once cannot both get the last try.
 *
 * @internal
 */
final readonly class StaffTwoFactorState
{
    public const string TABLE = 'auth_staff_2fa';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect(config('Auth')->DBGroup);
    }

    /**
     * Counts a code mail if the cooldown and the daily cap allow it.
     */
    public function reserveMail(int $userId, int $cooldown, int $dailyLimit): bool
    {
        $this->ensure($userId);

        $now   = Time::now();
        $today = $now->toDateString();

        // MySQL assigns left to right: mail_count reads the old mail_day
        $this->db->query(
            'UPDATE ' . $this->table() . ' SET'
            . ' mail_count = CASE WHEN mail_day = ? THEN mail_count + 1 ELSE 1 END,'
            . ' mail_day = ?, mail_sent_at = ?'
            . ' WHERE user_id = ?'
            . ' AND (mail_sent_at IS NULL OR mail_sent_at <= ?)'
            . ' AND (mail_day IS NULL OR mail_day <> ? OR mail_count < ?)',
            [
                $today,
                $today,
                $now->toDateTimeString(),
                $userId,
                $now->subSeconds(max(1, $cooldown))->toDateTimeString(),
                $today,
                max(1, $dailyLimit),
            ],
        );

        return $this->db->affectedRows() === 1;
    }

    /**
     * The code was mailed: its tries start from zero.
     */
    public function mailed(int $userId, int $identityId): void
    {
        $this->ensure($userId);
        $this->db->table(self::TABLE)->where('user_id', $userId)->update([
            'mailed_identity_id' => $identityId,
            'code_attempts'      => 0,
        ]);
    }

    public function mailedIdentityId(int $userId): ?int
    {
        $id = $this->row($userId)['mailed_identity_id'] ?? null;

        return $id === null ? null : (int) $id;
    }

    /**
     * Takes a try on the mailed code. Returns the tries used so far, or
     * null when there were none left.
     */
    public function takeCodeTry(int $userId, int $max): ?int
    {
        $this->ensure($userId);
        $this->db->query(
            'UPDATE ' . $this->table() . ' SET code_attempts = code_attempts + 1 WHERE user_id = ? AND code_attempts < ?',
            [$userId, max(1, $max)],
        );

        if ($this->db->affectedRows() !== 1) {
            return null;
        }

        return (int) ($this->row($userId)['code_attempts'] ?? 0);
    }

    /**
     * Takes a try from the user's budget, which starts over $window
     * seconds after the last try taken. Returns the tries used, or null
     * when the budget is used up.
     */
    public function takeBudget(int $userId, int $max, int $window): ?int
    {
        $this->ensure($userId);

        $now    = Time::now();
        $cutoff = $now->subSeconds($window)->toDateTimeString();

        $this->db->query(
            'UPDATE ' . $this->table() . ' SET'
            . ' failures = CASE WHEN last_failure_at IS NULL OR last_failure_at < ? THEN 1 ELSE failures + 1 END,'
            . ' last_failure_at = ?'
            . ' WHERE user_id = ?'
            . ' AND (failures < ? OR last_failure_at IS NULL OR last_failure_at < ?)',
            [$cutoff, $now->toDateTimeString(), $userId, max(1, $max), $cutoff],
        );

        if ($this->db->affectedRows() !== 1) {
            return null;
        }

        return (int) ($this->row($userId)['failures'] ?? 0);
    }

    /**
     * Whether the budget is used up.
     */
    public function locked(int $userId, int $max, int $window): bool
    {
        $row = $this->row($userId);

        if ($row === null || $row['last_failure_at'] === null) {
            return false;
        }

        return (int) $row['failures'] >= max(1, $max)
            && (string) $row['last_failure_at'] >= Time::now()->subSeconds($window)->toDateTimeString();
    }

    /**
     * The right code: the tries and the budget start over and the code
     * is used.
     */
    public function succeeded(int $userId): void
    {
        $this->db->table(self::TABLE)->where('user_id', $userId)->update([
            'mailed_identity_id' => null,
            'code_attempts'      => 0,
            'failures'           => 0,
            'last_failure_at'    => null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $userId): ?array
    {
        /** @var array<string, mixed>|null */
        return $this->db->table(self::TABLE)->where('user_id', $userId)->get()->getRowArray();
    }

    private function ensure(int $userId): void
    {
        $this->db->table(self::TABLE)->ignore(true)->insert(['user_id' => $userId]);
    }

    private function table(): string
    {
        return $this->db->escapeIdentifiers($this->db->prefixTable(self::TABLE));
    }
}
