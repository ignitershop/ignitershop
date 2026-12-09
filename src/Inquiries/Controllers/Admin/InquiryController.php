<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Models\TaxClassModel;

/**
 * Admin screens of requests of every type: the list (type
 * and status filters and search through htmx), the detail with the photos,
 * sending or revising the quote, and declining.
 */
class InquiryController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'form'];

    /**
     * GET admin/inquiries?type=&status=&q=&page=
     */
    public function index(): string
    {
        $data = $this->listData(
            $this->statusFilter((string) $this->request->getGet('status')),
            self::query($this->request->getGet('q')),
            (int) $this->request->getGet('page'),
            $this->typeFilter((string) $this->request->getGet('type')),
        );

        return view($this->wantsFragment() ? 'IgniterShop\Inquiries\Views\Admin\_table' : 'IgniterShop\Inquiries\Views\Admin\index', $data);
    }

    /**
     * GET admin/inquiries/{id}
     */
    public function show(string $id): string
    {
        $inquiry     = $this->inquiry($id);
        $order       = $inquiry->order_id !== null ? model(OrderModel::class, false)->find($inquiry->order_id) : null;
        $flashErrors = session()->getFlashdata('errors');
        $config      = config(InquiriesConfig::class);

        return view('IgniterShop\Inquiries\Views\Admin\show', [
            'inquiry'    => $inquiry,
            'order'      => $order instanceof Order ? $order : null,
            'taxClasses' => $this->taxClassOptions(),
            'form'       => $this->quoteForm($inquiry, $config),
            'config'     => $config,
            'errors'     => is_array($flashErrors) ? $flashErrors : [],
        ]);
    }

    /**
     * GET admin/inquiries/{id}/photos/{index}: the stored JPEG, never from
     * the web root.
     */
    public function photo(string $id, string $index): ResponseInterface
    {
        $inquiry = $this->inquiry($id);
        $file    = (new InquiryService())->photoFile($inquiry, (int) $index);

        if ($file === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->setHeader('Content-Disposition', 'inline; filename="' . $inquiry->number . '-' . ((int) $index + 1) . '.jpg"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((string) file_get_contents($file));
    }

    /**
     * POST admin/inquiries/{id}/quote (price, tax_class_id, production_days,
     * valid_until, quote_message)
     */
    public function quote(string $id): RedirectResponse
    {
        $inquiry = $this->inquiry($id);
        $back    = redirect()->to(url_to('admin-inquiry-show', $inquiry->id));
        $post    = $this->request->getPost(['price', 'tax_class_id', 'production_days', 'valid_until', 'quote_message']);
        $userId  = auth()->id();

        try {
            (new InquiryService())->quote($inquiry, is_array($post) ? $post : [], $userId === null ? null : (int) $userId);
        } catch (InquiryException $e) {
            return $back->withInput()->with('errors', $e->getErrors());
        }

        return $back->with('message', lang('Inquiries.admin.quoteSent'));
    }

    /**
     * POST admin/inquiries/{id}/decline (decline_message)
     */
    public function decline(string $id): RedirectResponse
    {
        $inquiry = $this->inquiry($id);
        $back    = redirect()->to(url_to('admin-inquiry-show', $inquiry->id));
        $message = $this->request->getPost('decline_message');

        try {
            (new InquiryService())->decline($inquiry, is_string($message) ? $message : null);
        } catch (InquiryException $e) {
            return $back->with('errors', $e->getErrors());
        }

        return $back->with('message', lang('Inquiries.admin.declined'));
    }

    /**
     * The quote form's values: the last input, else the current quote, else
     * defaults (standard VAT, the default validity).
     *
     * @return array{price: string, tax_class_id: string, production_days: string, valid_until: string, quote_message: string}
     */
    private function quoteForm(Inquiry $inquiry, InquiriesConfig $config): array
    {
        $classes  = model(TaxClassModel::class, false);
        $standard = $classes->inForce('standard', Time::today()->toDateString());
        $chosen   = $inquiry->tax_class_id === null ? null : ($classes->offeredId($inquiry->tax_class_id) ?? $inquiry->tax_class_id);
        $values   = [
            'price'           => $inquiry->price_gross !== null ? Money::toEuros($inquiry->price_gross) : $this->catalogPrice($inquiry),
            'tax_class_id'    => (string) ($chosen ?? ($standard instanceof TaxClass ? $standard->id : '')),
            'production_days' => $inquiry->production_days !== null ? (string) $inquiry->production_days : $this->catalogLeadTime($inquiry),
            'valid_until'     => $inquiry->valid_until !== null && $inquiry->isValidOn()
                ? $inquiry->valid_until
                : Time::today()->addDays($config->defaultValidityDays)->toDateString(),
            'quote_message' => (string) ($inquiry->quote_message ?? ''),
        ];

        foreach (array_keys($values) as $field) {
            $old = old($field);

            if (is_string($old)) {
                $values[$field] = $old;
            }
        }

        return $values;
    }

    /**
     * @return array<int, string>
     */
    private function taxClassOptions(): array
    {
        $today = Time::today()->toDateString();

        /** @var list<TaxClass> $classes */
        $classes = model(TaxClassModel::class, false)
            ->where('valid_from <=', $today)
            ->groupStart()->where('valid_to')->orWhere('valid_to >=', $today)->groupEnd()
            ->orderBy('rate', 'DESC')
            ->findAll();
        $options = [];

        foreach ($classes as $class) {
            $options[(int) $class->id] = lang('Inquiries.admin.taxClassOption', [$class->getLabel(), $class->rateLabel()]);
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function listData(string $status, string $query, int $page, string $type): array
    {
        $perPage = config(InquiriesConfig::class)->perPage;
        $page    = max(1, $page);
        $result  = model(InquiryModel::class, false)->search($status, $query, $page, $perPage, $type);

        return [
            'inquiries' => $result['inquiries'],
            'total'     => $result['total'],
            'page'      => $page,
            'pageCount' => max(1, (int) ceil($result['total'] / $perPage)),
            'status'    => $status,
            'q'         => $query,
            'type'      => $type,
            'types'     => service('inquiryTypes')->all(),
            'statuses'  => InquiryStatus::cases(),
        ];
    }

    private function statusFilter(string $value): string
    {
        return InquiryStatus::tryFrom($value) instanceof InquiryStatus ? $value : '';
    }

    private function typeFilter(string $value): string
    {
        return service('inquiryTypes')->has($value) ? $value : '';
    }

    private static function query(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    private function inquiry(string $id): Inquiry
    {
        $inquiry = model(InquiryModel::class, false)->find((int) $id);

        if (! $inquiry instanceof Inquiry) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $inquiry;
    }

    /**
     * A first quote starts from the chosen variant's lead time; empty when
     * it has none.
     */
    private function catalogLeadTime(Inquiry $inquiry): string
    {
        $variant = $inquiry->variant_id === null ? null : model(ProductVariantModel::class, false)->find($inquiry->variant_id);

        return $variant instanceof ProductVariant && $variant->lead_time_days !== null ? (string) $variant->lead_time_days : '';
    }

    /**
     * A first quote starts from the chosen variant's shop price, which for
     * a personalised variant already includes the personalisation; empty when
     * there is none.
     */
    private function catalogPrice(Inquiry $inquiry): string
    {
        if ($inquiry->variant_id === null) {
            return '';
        }

        $variant = model(ProductVariantModel::class, false)->find($inquiry->variant_id);

        return $variant instanceof ProductVariant ? Money::toEuros($variant->price_gross) : '';
    }
}
