<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Entities\ComplaintPhoto;
use IgniterShop\Returns\Enums\ComplaintStatus;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\ComplaintPhotos;
use IgniterShop\Returns\Libraries\GatewayRefund;
use IgniterShop\Returns\Models\ComplaintModel;
use IgniterShop\Returns\Models\ComplaintPhotoModel;
use IgniterShop\Returns\Services\ComplaintService;

/**
 * Admin screens of complaints: the register (status changes inline
 * through htmx), the detail with the photos, and status changes.
 */
class ComplaintController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    /**
     * GET admin/complaints?status=&q=&page=
     */
    public function index(): string
    {
        $data = $this->listData(
            $this->statusFilter((string) $this->request->getGet('status')),
            self::query($this->request->getGet('q')),
            (int) $this->request->getGet('page'),
        );

        return view($this->wantsFragment() ? 'IgniterShop\Returns\Views\Admin\complaints\_table' : 'IgniterShop\Returns\Views\Admin\complaints\index', $data);
    }

    /**
     * GET admin/complaints/{id}
     */
    public function show(string $id): string
    {
        $complaint = $this->complaint($id);
        $order     = model(OrderModel::class, false)->find($complaint->order_id);
        assert($order instanceof Order);

        return view('IgniterShop\Returns\Views\Admin\complaints\show', [
            'complaint' => $complaint,
            'photos'    => model(ComplaintPhotoModel::class, false)->forComplaint($complaint->id, $complaint->photo_path),
            'order'     => $order,
            'next'      => $complaint->status()->next(),
            'refund'    => (new GatewayRefund())->form($order),
            'refundUrl' => url_to('admin-complaint-refund', $complaint->id),
        ]);
    }

    /**
     * POST admin/complaints/{id}/refund (amount in euros, confirm): a
     * refund or a discount through the payment gateway of the order.
     */
    public function refund(string $id): RedirectResponse
    {
        $complaint = $this->complaint($id);
        $order     = model(OrderModel::class, false)->find($complaint->order_id);
        assert($order instanceof Order);

        $userId = auth()->id();
        $errors = (new GatewayRefund())->handle($order, (array) $this->request->getPost(['amount', 'confirm']), lang('Returns.refund.noteComplaint', [$complaint->number]), $userId !== null ? (int) $userId : null);
        $back   = redirect()->to(url_to('admin-complaint-show', $complaint->id));

        return $errors === [] ? $back->with('message', lang('Returns.refund.done')) : $back->with('errors', $errors);
    }

    /**
     * GET admin/complaints/{id}/photo: the first photo, the address the
     * single-photo views used.
     */
    public function photo(string $id): ResponseInterface
    {
        $complaint = $this->complaint($id);
        $first     = model(ComplaintPhotoModel::class, false)->forComplaint($complaint->id, $complaint->photo_path)[0] ?? null;

        return $this->image($complaint, $first?->path, 1);
    }

    /**
     * GET admin/complaints/{id}/photos/{photo id}: a stored JPEG, never
     * from the web root, only of this complaint.
     */
    public function photoFile(string $id, string $photoId): ResponseInterface
    {
        $complaint = $this->complaint($id);
        $model     = model(ComplaintPhotoModel::class, false);
        $photo     = $model->isAvailable() ? $model->where('complaint_id', $complaint->id)->find((int) $photoId) : null;

        return $this->image($complaint, $photo instanceof ComplaintPhoto ? $photo->path : null, $photo instanceof ComplaintPhoto ? $photo->position + 1 : 1);
    }

    /**
     * POST admin/complaints/{id}/status (status, resolution). From the
     * list (htmx) it answers with the list partial, otherwise with a
     * redirect to the detail.
     */
    public function status(string $id): RedirectResponse|string
    {
        $complaint = $this->complaint($id);
        $to        = ComplaintStatus::tryFrom((string) $this->request->getPost('status'));
        $errors    = [];

        try {
            if (! $to instanceof ComplaintStatus) {
                throw ReturnsException::forKey('status', 'status');
            }

            (new ComplaintService())->changeStatus($complaint, $to, (string) $this->request->getPost('resolution'));
        } catch (ReturnsException $e) {
            $errors = $e->getErrors();
        }

        if ($this->wantsFragment()) {
            return view('IgniterShop\Returns\Views\Admin\complaints\_table', [
                ...$this->listData(
                    $this->statusFilter((string) $this->request->getPost('list_status')),
                    self::query($this->request->getPost('list_q')),
                    (int) $this->request->getPost('list_page'),
                ),
                'message' => $errors === [] ? lang('Returns.admin.statusChanged') : null,
                'errors'  => $errors,
            ]);
        }

        $back = redirect()->to(url_to('admin-complaint-show', $complaint->id));

        return $errors === [] ? $back->with('message', lang('Returns.admin.statusChanged')) : $back->with('errors', $errors);
    }

    /**
     * @return array<string, mixed>
     */
    private function listData(string $status, string $query, int $page): array
    {
        $perPage = config(ReturnsConfig::class)->perPage;
        $page    = max(1, $page);
        $result  = model(ComplaintModel::class, false)->search($status, $query, $page, $perPage);

        return [
            'complaints' => $result['complaints'],
            'total'      => $result['total'],
            'page'       => $page,
            'pageCount'  => max(1, (int) ceil($result['total'] / $perPage)),
            'status'     => $status,
            'q'          => $query,
            'statuses'   => ComplaintStatus::cases(),
            'message'    => null,
            'errors'     => [],
        ];
    }

    private function statusFilter(string $value): string
    {
        return ComplaintStatus::tryFrom($value) instanceof ComplaintStatus ? $value : '';
    }

    private static function query(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    private function image(Complaint $complaint, ?string $path, int $number): ResponseInterface
    {
        $file = (new ComplaintPhotos())->file($path);

        if ($file === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->setHeader('Content-Disposition', 'inline; filename="' . $complaint->number . '-' . $number . '.jpg"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((string) file_get_contents($file));
    }

    private function complaint(string $id): Complaint
    {
        $complaint = model(ComplaintModel::class, false)->find((int) $id);

        if (! $complaint instanceof Complaint) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $complaint;
    }
}
