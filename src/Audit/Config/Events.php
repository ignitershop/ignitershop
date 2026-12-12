<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\PasswordService;
use IgniterShop\Users\Services\StaffService;

/*
 * Audit log entries from other domains' events, written with ids and
 * generic types so Audit does not depend on those domains. Catalog and page
 * changes are logged by their models (IgniterShop\Audit\Models\Auditable),
 * order changes by Orders itself (Orders/Config/Events.php).
 */

// Customers (CustomerService, the Account GDPR services). The log keeps
// which fields changed, never their values: an anonymised customer must
// not live on in the log.
Events::on('customer.updated', static function (int $customerId, array $before = [], array $after = []): void {
    $changes = AuditLogger::diff($before, $after);

    if ($changes !== []) {
        (new AuditLogger())->log('customer.updated', 'customer', $customerId, AuditLogger::withoutValues($changes));
    }
});

Events::on('customer.exported', static function (int $customerId): void {
    (new AuditLogger())->log('customer.exported', 'customer', $customerId);
});

// The reason is typed by staff, who are told to leave personal data out.
Events::on('customer.anonymised', static function (int $customerId, string $reason = '', bool $accountDeleted = false): void {
    (new AuditLogger())->log('customer.anonymised', 'customer', $customerId, AuditLogger::diff([], [
        'reason'          => $reason,
        'account_deleted' => $accountDeleted ? 1 : 0,
    ]));
});

// A deleted account (IgniterShop\Account\Services\AccountDeletion). The
// user row is gone, so a customer deleting their own account is logged
// without a user; staff erasing a customer are logged as themselves.
Events::on('account.deleted', static function (int $userId): void {
    $logger = new AuditLogger();

    if (AuditLogger::currentUserId() === $userId) {
        $logger->logWithoutUser('user.deleted', 'user', $userId, AuditLogger::diff([], ['by_customer' => 1]));

        return;
    }

    $logger->log('user.deleted', 'user', $userId);
});

// An account never activated, deleted by `users:prune-inactive`.
Events::on('user.pruned', static function (int $userId): void {
    (new AuditLogger())->logWithoutUser('user.pruned', 'user', $userId);
});

// Returns: status changes of withdrawals and complaints by staff.
Events::on('withdrawal.statusChanged', static function (object $withdrawal, ?BackedEnum $from = null, ?BackedEnum $to = null): void {
    (new AuditLogger())->log('withdrawal.status', 'withdrawal', (int) ($withdrawal->id ?? 0), AuditLogger::diff(['status' => $from], ['status' => $to]));
});

Events::on('complaint.statusChanged', static function (object $complaint, ?BackedEnum $from = null, ?BackedEnum $to = null): void {
    (new AuditLogger())->log('complaint.status', 'complaint', (int) ($complaint->id ?? 0), AuditLogger::diff(['status' => $from], ['status' => $to]));
});

// Inquiries: status changes (staff, the customer accepting, the expire job)
// and every quote sent or revised, with the old price, VAT class, production
// time and validity.
Events::on('inquiry.statusChanged', static function (object $inquiry, ?BackedEnum $from = null, ?BackedEnum $to = null): void {
    (new AuditLogger())->log('inquiry.status', 'inquiry', (int) ($inquiry->id ?? 0), AuditLogger::diff(['status' => $from], ['status' => $to]));
});

Events::on('inquiry.quoted', static function (object $inquiry, array $before = []): void {
    $after = [];

    foreach (array_keys($before) as $field) {
        $after[$field] = $inquiry->{$field} ?? null;
    }

    (new AuditLogger())->log('inquiry.quoted', 'inquiry', (int) ($inquiry->id ?? 0), AuditLogger::diff($before, $after));
});

// Shop settings: `settings.saved` (string $group, array $before, array $after).
Events::on('settings.saved', static function (string $group = '', array $before = [], array $after = []): void {
    $changes = [];

    foreach (AuditLogger::diff($before, $after) as $field => $change) {
        $changes[$group . '.' . $field] = $change;
    }

    if ($changes !== []) {
        (new AuditLogger())->log('settings.updated', 'settings', null, $changes);
    }
});

// Staff management (IgniterShop\Users\Services\StaffService).
Events::on('staff.invited', static function (User $user, string $group = ''): void {
    (new AuditLogger())->log('user.invited', 'user', (int) $user->id, AuditLogger::diff([], ['email' => $user->email, 'group' => $group]));
});

Events::on('staff.created', static function (User $user, string $group = ''): void {
    (new AuditLogger())->log('user.created', 'user', (int) $user->id, AuditLogger::diff([], ['email' => $user->email, 'group' => $group]));
});

Events::on('staff.groupChanged', static function (User $user, string $from = '', string $to = ''): void {
    (new AuditLogger())->log('user.group', 'user', (int) $user->id, AuditLogger::diff(['group' => $from], ['group' => $to]));
});

Events::on('staff.deactivated', static function (User $user): void {
    (new AuditLogger())->log('user.deactivated', 'user', (int) $user->id);
});

Events::on('staff.activated', static function (User $user): void {
    (new AuditLogger())->log('user.activated', 'user', (int) $user->id);
});

Events::on('staff.passwordResetForced', static function (User $user): void {
    (new AuditLogger())->log('user.passwordResetForced', 'user', (int) $user->id);
});

Events::on(PasswordService::EVENT, static function (User $user): void {
    if (StaffService::isStaff($user)) {
        (new AuditLogger())->log('user.passwordSet', 'user', (int) $user->id, [], (int) $user->id);
    }
});

Events::on(PasswordService::CHANGED_EVENT, static function (User $user): void {
    if (StaffService::isStaff($user)) {
        (new AuditLogger())->log('user.passwordChanged', 'user', (int) $user->id, [], (int) $user->id);
    }
});

// Staff logins and logouts (Shield events). Customers are not logged.
Events::on('login', static function (User $user): void {
    if (StaffService::isStaff($user)) {
        (new AuditLogger())->log('user.login', 'user', (int) $user->id, [], (int) $user->id);
    }
});

Events::on('logout', static function (User $user): void {
    if (StaffService::isStaff($user)) {
        (new AuditLogger())->log('user.logout', 'user', (int) $user->id, [], (int) $user->id);
    }
});

// The e-mailed staff login code was entered wrong too often and the
// pending login ended (StaffEmail2FA). The entry carries the request's IP.
Events::on('staff.twoFactorLocked', static function (User $user): void {
    (new AuditLogger())->log('user.twoFactorLocked', 'user', (int) $user->id, [], (int) $user->id);
});

Events::on('failedLogin', static function (array $credentials): void {
    $email = $credentials['email'] ?? null;

    if (! is_string($email) || $email === '') {
        return;
    }

    $user = model(UserModel::class, false)->findByCredentials(['email' => $email]);

    if ($user instanceof User && StaffService::isStaff($user)) {
        (new AuditLogger())->log('user.loginFailed', 'user', (int) $user->id);
    }
});
