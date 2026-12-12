<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Enums\ComplaintStatus;
use IgniterShop\Returns\Enums\DesiredResolution;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\ComplaintPhotos;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Models\ComplaintModel;
use IgniterShop\Returns\Models\ComplaintPhotoModel;
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * Submits complaints and changes their status.
 *
 * submit() stores the photos first (when there are any; if one is refused,
 * the ones already stored are deleted again), then numbers and writes the
 * complaint and its photo rows in one transaction, and queues the confirmation to
 * the customer (with the handling deadline) and the notification to the
 * seller. changeStatus() follows ComplaintStatus; a final status needs a
 * resolution text. It fires `complaint.statusChanged` (Complaint, from,
 * to) and e-mails the customer.
 *
 * @internal
 */
final readonly class ComplaintService
{
    use RunsInTransaction;

    private ReturnsConfig $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private ComplaintModel $complaints;
    private ComplaintPhotoModel $photoRows;
    private ComplaintNumberGenerator $numbers;
    private ComplaintPhotos $photos;
    private ReturnsMailer $mailer;

    public function __construct(?ReturnsConfig $config = null, ?ComplaintPhotos $photos = null, ?ReturnsMailer $mailer = null)
    {
        $this->config     = $config ?? config(ReturnsConfig::class);
        $this->db         = db_connect();
        $this->complaints = model(ComplaintModel::class, false);
        $this->photoRows  = model(ComplaintPhotoModel::class, false);
        $this->numbers    = new ComplaintNumberGenerator($this->db);
        $this->photos     = $photos ?? new ComplaintPhotos($this->config);
        $this->mailer     = $mailer ?? new ReturnsMailer();
    }

    /**
     * @param list<string> $photos readable uploaded files, at most Returns::$photoMaxCount
     *
     * @throws ReturnsException
     */
    public function submit(Order $order, int $orderItemId, string $description, string $desiredResolution, array $photos, ?string $ipAddress, string $locale): Complaint
    {
        if ($order->isCancelled()) {
            throw ReturnsException::forKey('order', 'orderCancelled');
        }

        $item = $this->item($order, $orderItemId);

        $description = trim($description);

        if (mb_strlen($description) < 10 || mb_strlen($description) > 5000) {
            throw ReturnsException::forKey('description', 'description');
        }

        $resolution = DesiredResolution::tryFrom($desiredResolution);

        if (! $resolution instanceof DesiredResolution) {
            throw ReturnsException::forKey('desired_resolution', 'desiredResolution');
        }

        // Code deployed before its migration: no table for more than the first photo
        $limit = $this->photoRows->isAvailable() ? $this->config->photoMaxCount : min(1, $this->config->photoMaxCount);

        if (count($photos) > $limit) {
            throw ReturnsException::withErrors(['photo' => lang('Returns.errors.photoTooMany', [$limit])]);
        }

        $paths = $this->storePhotos($photos);

        try {
            $id = $this->transaction($this->db, function () use ($order, $item, $description, $resolution, $paths, $ipAddress, $locale): int {
                $now = Time::now();
                $id  = $this->complaints->insert([
                    'public_id'          => (new Uuid())->ulid()->toBase32(),
                    'number'             => $this->numbers->next($now),
                    'order_id'           => $order->id,
                    'order_item_id'      => $item->id,
                    'sku'                => $item->sku,
                    'item_name'          => $item->name,
                    'variant_label'      => $item->variant_label,
                    'description'        => $description,
                    'desired_resolution' => $resolution->value,
                    // The first photo also stays in the old column, see the migration
                    'photo_path'   => $paths[0] ?? null,
                    'status'       => ComplaintStatus::Received->value,
                    'name'         => mb_substr(trim((string) ($order->billing_address['name'] ?? '')), 0, 255),
                    'email'        => $order->email,
                    'locale'       => in_array($locale, config('App')->supportedLocales, true) ? $locale : $order->locale,
                    'ip_address'   => $ipAddress,
                    'submitted_at' => $now->toDateTimeString(),
                    'due_at'       => $now->addDays($this->config->complaintDays)->toDateTimeString(),
                ]);

                if ($id === false) {
                    throw ReturnsException::withErrors($this->complaints->errors());
                }

                foreach ($this->photoRows->isAvailable() ? $paths : [] as $position => $path) {
                    if ($this->photoRows->insert(['complaint_id' => $id, 'path' => $path, 'position' => $position]) === false) {
                        throw ReturnsException::withErrors($this->photoRows->errors());
                    }
                }

                return (int) $id;
            });
        } catch (Throwable $e) {
            $this->deleteFiles($paths);

            throw $e;
        }

        $complaint = $this->complaints->find($id);
        assert($complaint instanceof Complaint);

        $this->mailer->queue(ReturnsMailer::COMPLAINT, $complaint->id, ReturnsMailer::RECEIVED);
        $this->mailer->queue(ReturnsMailer::COMPLAINT, $complaint->id, ReturnsMailer::SELLER);

        Events::trigger('complaint.submitted', $complaint);

        return $complaint;
    }

    /**
     * @throws ReturnsException when the transition is not allowed or a final status has no resolution
     */
    public function changeStatus(Complaint $complaint, ComplaintStatus $to, ?string $resolution = null): Complaint
    {
        $from = $complaint->status();

        if (! $from->canChangeTo($to)) {
            throw ReturnsException::withErrors(['status' => lang('Returns.errors.transition', [$from->label(), $to->label()])]);
        }

        $resolution = trim((string) $resolution);

        if ($to->needsResolution() && $resolution === '') {
            throw ReturnsException::forKey('resolution', 'resolutionRequired');
        }

        $now = Time::now()->toDateTimeString();
        $row = ['status' => $to->value, 'status_changed_at' => $now];

        if ($resolution !== '') {
            $row['resolution'] = mb_substr($resolution, 0, 2000);
        }

        if ($to->isFinal()) {
            $row['resolved_at'] = $now;
        }

        $this->complaints->where('status', $from->value)->update($complaint->id, $row);

        if ($this->db->affectedRows() !== 1) {
            throw ReturnsException::withErrors(['status' => lang('Returns.errors.transition', [$from->label(), $to->label()])]);
        }

        $complaint = $this->complaints->find($complaint->id);
        assert($complaint instanceof Complaint);

        Events::trigger('complaint.statusChanged', $complaint, $from, $to);
        $this->mailer->queue(ReturnsMailer::COMPLAINT, $complaint->id, ReturnsMailer::STATUS);

        return $complaint;
    }

    /**
     * Stores every file or none: when one is refused, the ones stored
     * before it are deleted again.
     *
     * @param list<string> $files
     *
     * @return list<string> the stored paths, in the order of the files
     *
     * @throws ReturnsException
     */
    private function storePhotos(array $files): array
    {
        $paths = [];

        try {
            foreach ($files as $file) {
                $paths[] = $this->photos->store($file);
            }
        } catch (Throwable $e) {
            $this->deleteFiles($paths);

            throw $e;
        }

        return $paths;
    }

    /**
     * @param list<string> $paths
     */
    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            $this->photos->delete($path);
        }
    }

    /**
     * @throws ReturnsException
     */
    private function item(Order $order, int $orderItemId): OrderItem
    {
        $item = model(OrderItemModel::class, false)->where('order_id', $order->id)->find($orderItemId);

        if (! $item instanceof OrderItem) {
            throw ReturnsException::forKey('order_item_id', 'item');
        }

        return $item;
    }
}
