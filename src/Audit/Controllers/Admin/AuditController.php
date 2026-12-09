<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Controllers\Admin;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Audit\Models\AuditLogModel;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;

/**
 * The audit log with filters by user, subject and date.
 */
class AuditController extends BaseController
{
    public const int PER_PAGE = 50;

    /**
     * Subject types the filter offers.
     *
     * @var list<string>
     */
    public const array SUBJECT_TYPES = ['product', 'product_variant', 'category', 'page', 'order', 'customer', 'withdrawal', 'complaint', 'inquiry', 'settings', 'user', 'shipping_method', 'payment_method', 'tax_class'];

    /**
     * GET admin/audit?user_id=&subject_type=&subject_id=&date_from=&date_to=&page=
     */
    public function index(): string
    {
        $filters = [
            'user_id'      => $this->positiveInt('user_id'),
            'subject_type' => in_array($this->request->getGet('subject_type'), self::SUBJECT_TYPES, true) ? (string) $this->request->getGet('subject_type') : '',
            'subject_id'   => $this->positiveInt('subject_id'),
            'date_from'    => $this->date('date_from'),
            'date_to'      => $this->date('date_to'),
        ];
        $page   = max(1, (int) $this->request->getGet('page'));
        $result = model(AuditLogModel::class, false)->search($filters, $page, self::PER_PAGE);

        return view('IgniterShop\Audit\Views\Admin\index', [
            'logs'         => $result['logs'],
            'total'        => $result['total'],
            'page'         => $page,
            'pageCount'    => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'filters'      => $filters,
            'subjectTypes' => self::SUBJECT_TYPES,
            'staff'        => $this->staff(),
            'users'        => $this->userNames(array_map(static fn ($log): ?int => $log->user_id, $result['logs'])),
        ]);
    }

    /**
     * Staff for the user filter: id => e-mail.
     *
     * @return array<int, string>
     */
    private function staff(): array
    {
        $staff = [];

        foreach ((new StaffService())->all() as $user) {
            $staff[(int) $user->id] = (string) $user->email;
        }

        return $staff;
    }

    /**
     * @param list<int|null> $ids
     *
     * @return array<int, string> id => e-mail
     */
    private function userNames(array $ids): array
    {
        $ids   = array_values(array_unique(array_filter($ids, static fn (?int $id): bool => $id !== null)));
        $names = [];

        if ($ids === []) {
            return $names;
        }

        /** @var list<User> $users */
        $users = model(UserModel::class, false)->withIdentities()->whereIn('id', $ids)->findAll();

        foreach ($users as $user) {
            $names[(int) $user->id] = (string) ($user->email ?? $user->username ?? $user->id);
        }

        return $names;
    }

    private function positiveInt(string $key): ?int
    {
        $value = $this->request->getGet($key);

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function date(string $key): string
    {
        $value = $this->request->getGet($key);

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return '';
        }

        [$year, $month, $day] = array_map(intval(...), explode('-', $value));

        return checkdate($month, $day, $year) ? $value : '';
    }
}
