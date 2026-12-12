<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Orders\Libraries\OrderItemImages;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Enums\DesiredResolution;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\OrderPageFrame;
use IgniterShop\Returns\Models\ComplaintModel;
use IgniterShop\Returns\Services\ComplaintService;
use Override;

/**
 * The complaint (reklamácia) form, its submission and the confirmation page.
 */
class ComplaintController extends ReturnsController
{
    /**
     * GET complaint/{order public id}
     */
    public function form(string $publicId): string
    {
        $order = $this->accessibleOrder($publicId);

        $this->noIndex();

        $items = model(OrderItemModel::class, false)->forOrder($order->id);

        return view('IgniterShop\Returns\Views\Shop\complaint_form', OrderPageFrame::for($order) + [
            'order'         => $order,
            'items'         => $items,
            'itemImages'    => (new OrderItemImages())->forPage($items, 64),
            'resolutions'   => DesiredResolution::cases(),
            'complaintDays' => config(ReturnsConfig::class)->complaintDays,
            'photoMaxCount' => config(ReturnsConfig::class)->photoMaxCount,
        ]);
    }

    /**
     * POST complaint/{order public id} (order_item_id, description,
     * desired_resolution, photo[])
     */
    public function submit(string $publicId): RedirectResponse
    {
        $order = $this->accessibleOrder($publicId);
        $back  = redirect()->route('complaint-form', [$order->public_id])->withInput();
        $files = [];

        foreach ($this->uploadedPhotos() as $photo) {
            if (! $photo->isValid()) {
                return $back->with('errors', ['photo' => lang('Returns.errors.photoUpload')]);
            }

            $files[] = $photo->getTempName();
        }

        try {
            $complaint = (new ComplaintService())->submit(
                $order,
                (int) $this->request->getPost('order_item_id'),
                (string) $this->request->getPost('description'),
                (string) $this->request->getPost('desired_resolution'),
                $files,
                $this->request->getIPAddress(),
                $this->locale(),
            );
        } catch (ReturnsException $e) {
            return $back->with('errors', $e->getErrors());
        }

        return redirect()->route('complaint-sent', [$complaint->public_id]);
    }

    /**
     * GET complaint/sent/{complaint public id}
     */
    public function sent(string $publicId): string
    {
        $complaint = model(ComplaintModel::class, false)->findByPublicId($publicId);

        if (! $complaint instanceof Complaint) {
            throw PageNotFoundException::forPageNotFound();
        }

        $order = $this->orderById($complaint->order_id);

        $this->noIndex();

        return view('IgniterShop\Returns\Views\Shop\complaint_sent', OrderPageFrame::for($order) + [
            'order'     => $order,
            'complaint' => $complaint,
        ]);
    }

    /**
     * The files of the `photo[]` field that were chosen (an empty slot, the
     * browser's answer when nothing was picked, is left out). A plain
     * `photo` field with one file works too.
     *
     * @return list<UploadedFile>
     */
    private function uploadedPhotos(): array
    {
        $files = $this->request->getFileMultiple('photo');

        if ($files === null || $files === []) {
            $single = $this->request->getFile('photo');
            $files  = $single instanceof UploadedFile ? [$single] : [];
        }

        return array_values(array_filter(
            $files,
            static fn (mixed $file): bool => $file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE,
        ));
    }

    #[Override]
    protected function kind(): string
    {
        return 'complaint';
    }
}
