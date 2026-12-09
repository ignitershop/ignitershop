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
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * Submits complaints and changes their status.
 *
 * submit() stores the photo first (when there is one), then numbers and
 * writes the complaint in one transaction, and queues the confirmation to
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
    private ComplaintNumberGenerator $numbers;
    private ComplaintPhotos $photos;
    private ReturnsMailer $mailer;

    public function __construct(?ReturnsConfig $config = null, ?ComplaintPhotos $photos = null, ?ReturnsMailer $mailer = null)
    {
        $this->config     = $config ?? config(ReturnsConfig::class);
        $this->db         = db_connect();
        $this->complaints = model(ComplaintModel::class, false);
        $this->numbers    = new ComplaintNumberGenerator($this->db);
        $this->photos     = $photos ?? new ComplaintPhotos($this->config);
        $this->mailer     = $mailer ?? new ReturnsMailer();
    }

    /**
     * @param string|null $photo a readable uploaded file, or null for none
     *
     * @throws ReturnsException
     */
    public function submit(Order $order, int $orderItemId, string $description, string $desiredResolution, ?string $photo, ?string $ipAddress, string $locale): Complaint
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

        $photoPath = $photo === null ? null : $this->photos->store($photo);

        try {
            $id = $this->transaction($this->db, function () use ($order, $item, $description, $resolution, $photoPath, $ipAddress, $locale): int {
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
                    'photo_path'         => $photoPath,
                    'status'             => ComplaintStatus::Received->value,
                    'name'               => mb_substr(trim((string) ($order->billing_address['name'] ?? '')), 0, 255),
                    'email'              => $order->email,
                    'locale'             => in_array($locale, config('App')->supportedLocales, true) ? $locale : $order->locale,
                    'ip_address'         => $ipAddress,
                    'submitted_at'       => $now->toDateTimeString(),
                    'due_at'             => $now->addDays($this->config->complaintDays)->toDateTimeString(),
                ]);

                if ($id === false) {
                    throw ReturnsException::withErrors($this->complaints->errors());
                }

                return (int) $id;
            });
        } catch (Throwable $e) {
            $this->photos->delete($photoPath);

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
