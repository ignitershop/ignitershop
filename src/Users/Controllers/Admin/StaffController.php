<?php

declare(strict_types=1);

namespace IgniterShop\Users\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Users\Config\AuthGroups;
use IgniterShop\Users\Exceptions\StaffException;
use IgniterShop\Users\Services\StaffService;

/**
 * Staff accounts: the list, inviting a new member, changing their group,
 * deactivating and reactivating, and forcing a password reset. The routes
 * need users.manage (superadmins only); the rules live in StaffService.
 */
class StaffController extends BaseController
{
    public function index(): string
    {
        $service = new StaffService();
        $rows    = [];

        foreach ($service->all() as $user) {
            $rows[] = [
                'id'          => (int) $user->id,
                'email'       => (string) $user->email,
                'username'    => (string) ($user->username ?? ''),
                'group'       => (string) StaffService::groupOf($user),
                'isBanned'    => $user->isBanned(),
                'forcedReset' => $user->getEmailIdentity()?->force_reset === true,
                'lastActive'  => $user->last_active?->toDateTimeString(),
                'isSelf'      => (int) $user->id === (int) auth()->id(),
            ];
        }

        return view('IgniterShop\Users\Views\Admin\Staff\index', [
            'rows'   => $rows,
            'groups' => $this->groups(),
        ]);
    }

    public function new(): string
    {
        return view('IgniterShop\Users\Views\Admin\Staff\new', [
            'groups' => $this->groups(),
        ]);
    }

    public function create(): RedirectResponse
    {
        $post  = $this->request->getPost(['email', 'group']);
        $rules = [
            'email' => ['label' => 'Users.emailLabel', 'rules' => 'required|max_length[254]|valid_email'],
            'group' => ['label' => 'Users.staff.group', 'rules' => 'required|in_list[' . implode(',', AuthGroups::STAFF_GROUPS) . ']'],
        ];

        if (! $this->validateData(is_array($post) ? $post : [], $rules)) {
            return redirect()->route('admin-staff-new')->withInput()->with('errors', $this->validator->getErrors());
        }

        $email = mb_strtolower(trim((string) $post['email']));

        try {
            (new StaffService())->invite($email, (string) $post['group']);
        } catch (StaffException $e) {
            return redirect()->route('admin-staff-new')->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin-staff')->with('message', lang('Users.staff.invited', [$email]));
    }

    public function group(int $id): RedirectResponse
    {
        $group = (string) $this->request->getPost('group');

        return $this->apply(lang('Users.staff.groupChanged'), fn (StaffService $service, User $target) => $service->changeGroup($this->actor(), $target, $group), $id);
    }

    public function deactivate(int $id): RedirectResponse
    {
        return $this->apply(lang('Users.staff.deactivated'), fn (StaffService $service, User $target) => $service->deactivate($this->actor(), $target), $id);
    }

    public function activate(int $id): RedirectResponse
    {
        return $this->apply(lang('Users.staff.activated'), static fn (StaffService $service, User $target) => $service->activate($target), $id);
    }

    public function forceReset(int $id): RedirectResponse
    {
        return $this->apply(lang('Users.staff.resetForced'), static fn (StaffService $service, User $target) => $service->forcePasswordReset($target), $id);
    }

    /**
     * @param callable(StaffService, User): void $change
     */
    private function apply(string $message, callable $change, int $id): RedirectResponse
    {
        $service = new StaffService();
        $target  = $service->find($id);

        if (! $target instanceof User) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $change($service, $target);
        } catch (StaffException $e) {
            return redirect()->route('admin-staff')->with('error', $e->getMessage());
        }

        return redirect()->route('admin-staff')->with('message', $message);
    }

    private function actor(): User
    {
        /** @var User */
        return auth()->user();
    }

    /**
     * @return array<string, string> group => title
     */
    private function groups(): array
    {
        $groups = [];

        foreach (AuthGroups::STAFF_GROUPS as $group) {
            $groups[$group] = lang('Users.staff.groups.' . $group);
        }

        return $groups;
    }
}
