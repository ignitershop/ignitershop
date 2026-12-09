<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\GatewayRefund;
use IgniterShop\Returns\Libraries\IbanCipher;
use IgniterShop\Returns\Libraries\WithdrawalRefund;
use IgniterShop\Returns\Models\WithdrawalModel;
use IgniterShop\Returns\Services\WithdrawalService;

/**
 * Admin screens of withdrawals: the list (status changes inline through
 * htmx), the detail and status changes.
 */
class WithdrawalController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    /**
     * GET admin/withdrawals?status=&page=
     */
    public function index(): string
    {
        $data = $this->listData($this->statusFilter('status'), (int) $this->request->getGet('page'));

        return view($this->wantsFragment() ? 'IgniterShop\Returns\Views\Admin\withdrawals\_table' : 'IgniterShop\Returns\Views\Admin\withdrawals\index', $data);
    }

    /**
     * GET admin/withdrawals/{id}
     */
    public function show(string $id): string
    {
        $withdrawal = $this->withdrawal($id);
        $order      = model(OrderModel::class, false)->find($withdrawal->order_id);
        assert($order instanceof Order);
        $amounts = (new WithdrawalRefund())->amounts($withdrawal, $order);

        return view('IgniterShop\Returns\Views\Admin\withdrawals\show', [
            'withdrawal' => $withdrawal,
            'order'      => $order,
            'iban'       => (new IbanCipher())->decrypt($withdrawal->iban_encrypted),
            'next'       => $withdrawal->status()->next(),
            'amounts'    => $amounts,
            'refund'     => (new GatewayRefund())->form($order, $amounts['total']),
            'refundUrl'  => url_to('admin-withdrawal-refund', $withdrawal->id),
        ]);
    }

    /**
     * POST admin/withdrawals/{id}/refund (amount in euros, confirm):
     * refunds through the payment gateway of the order.
     */
    public function refund(string $id): RedirectResponse
    {
        $withdrawal = $this->withdrawal($id);
        $order      = model(OrderModel::class, false)->find($withdrawal->order_id);
        assert($order instanceof Order);

        $userId = auth()->id();
        $errors = (new GatewayRefund())->handle($order, (array) $this->request->getPost(['amount', 'confirm']), lang('Returns.refund.noteWithdrawal', [$order->number]), $userId !== null ? (int) $userId : null);
        $back   = redirect()->to(url_to('admin-withdrawal-show', $withdrawal->id));

        return $errors === [] ? $back->with('message', lang('Returns.refund.done')) : $back->with('errors', $errors);
    }

    /**
     * POST admin/withdrawals/{id}/status (status, resolution). From the
     * list (htmx) it answers with the list partial, otherwise with a
     * redirect to the detail.
     */
    public function status(string $id): RedirectResponse|string
    {
        $withdrawal = $this->withdrawal($id);
        $to         = WithdrawalStatus::tryFrom((string) $this->request->getPost('status'));
        $errors     = [];

        try {
            if (! $to instanceof WithdrawalStatus) {
                throw ReturnsException::forKey('status', 'status');
            }

            (new WithdrawalService())->changeStatus($withdrawal, $to, (string) $this->request->getPost('resolution'));
        } catch (ReturnsException $e) {
            $errors = $e->getErrors();
        }

        if ($this->wantsFragment()) {
            return view('IgniterShop\Returns\Views\Admin\withdrawals\_table', [
                ...$this->listData($this->statusFilter('list_status', true), (int) $this->request->getPost('list_page')),
                'message' => $errors === [] ? lang('Returns.admin.statusChanged') : null,
                'errors'  => $errors,
            ]);
        }

        $back = redirect()->to(url_to('admin-withdrawal-show', $withdrawal->id));

        return $errors === [] ? $back->with('message', lang('Returns.admin.statusChanged')) : $back->with('errors', $errors);
    }

    /**
     * @return array<string, mixed>
     */
    private function listData(string $status, int $page): array
    {
        $perPage = config(ReturnsConfig::class)->perPage;
        $page    = max(1, $page);
        $result  = model(WithdrawalModel::class, false)->search($status, $page, $perPage);

        return [
            'withdrawals' => $result['withdrawals'],
            'total'       => $result['total'],
            'page'        => $page,
            'pageCount'   => max(1, (int) ceil($result['total'] / $perPage)),
            'status'      => $status,
            'statuses'    => WithdrawalStatus::cases(),
            'message'     => null,
            'errors'      => [],
        ];
    }

    private function statusFilter(string $key, bool $post = false): string
    {
        $value = $post ? $this->request->getPost($key) : $this->request->getGet($key);

        return is_string($value) && WithdrawalStatus::tryFrom($value) instanceof WithdrawalStatus ? $value : '';
    }

    private function withdrawal(string $id): Withdrawal
    {
        $withdrawal = model(WithdrawalModel::class, false)->find((int) $id);

        if (! $withdrawal instanceof Withdrawal) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $withdrawal;
    }
}
