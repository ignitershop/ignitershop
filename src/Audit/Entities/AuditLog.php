<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * One audit log entry.
 *
 * @property string                                                                                      $action
 * @property array<string, array{from: bool|float|int|string|null, to: bool|float|int|string|null}>|null $changes
 * @property Time|null                                                                                   $created_at
 * @property int                                                                                         $id
 * @property string|null                                                                                 $ip_address
 * @property int|null                                                                                    $subject_id
 * @property string|null                                                                                 $subject_type
 * @property string|null                                                                                 $user_agent
 * @property int|null                                                                                    $user_id
 */
class AuditLog extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'         => 'int',
        'user_id'    => '?int',
        'subject_id' => '?int',
        'changes'    => '?json-array',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at'];

    /**
     * The changed fields as rows for a diff table.
     *
     * @return list<array{field: string, from: string, to: string}>
     */
    public function diff(): array
    {
        $rows = [];

        foreach ($this->changes ?? [] as $field => $change) {
            $rows[] = [
                'field' => (string) $field,
                'from'  => self::display($change['from'] ?? null),
                'to'    => self::display($change['to'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * The translated action, or its code when it has no translation.
     */
    public function actionLabel(): string
    {
        $key   = 'Audit.actions.' . $this->action;
        $label = lang($key);

        return $label === $key ? $this->action : $label;
    }

    private static function display(bool|float|int|string|null $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? '1' : '0',
            default         => (string) $value,
        };
    }
}
