<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Contracts\InquiryTypeInterface;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Data\InquiryVariant;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Inquiries\Libraries\InquiryMailer;
use IgniterShop\Inquiries\Libraries\InquiryPhotos;
use IgniterShop\Inquiries\Libraries\InquiryTypeRegistry;
use IgniterShop\Inquiries\Models\InquiryModel;
use InvalidArgumentException;
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * A customer's new request of any registered type: the input validated
 * (the shared fields and the type's own), the product checked by the type,
 * the photos stored and re-encoded, the request numbered and stored with
 * the type's details; the confirmation and the seller's e-mail queued and
 * `inquiry.submitted` fired. From there the request goes the shared way
 * (InquiryService: quote, accept, decline, expire).
 *
 * The request forms of the platform call it, and so may an add-on's form
 * for its own type.
 */
class InquiryRequests
{
    use RunsInTransaction;

    /**
     * The shared form fields of every type; a type adds its own
     * (InquiryTypeInterface::fields()).
     */
    public const array FIELDS = ['product_id', 'variant_id', 'quantity', 'note', 'name', 'email', 'phone'];

    private readonly InquiriesConfig $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    private readonly InquiryModel $inquiries;
    private readonly InquiryPhotos $photos;
    private readonly InquiryMailer $mailer;
    private readonly InquiryTypeRegistry $types;

    /**
     * The arguments are for tests; an add-on calls it without any.
     */
    public function __construct(?InquiriesConfig $config = null, ?InquiryPhotos $photos = null, ?InquiryMailer $mailer = null, ?InquiryTypeRegistry $types = null)
    {
        $this->config    = $config ?? InquiriesConfig::current();
        $this->db        = db_connect();
        $this->inquiries = model(InquiryModel::class, false);
        $this->photos    = $photos ?? new InquiryPhotos($this->config);
        $this->mailer    = $mailer ?? new InquiryMailer();
        $this->types     = $types ?? service('inquiryTypes');
    }

    /**
     * The fields a request of the type reads from a form.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException when the type is not registered
     */
    public function fields(string $type): array
    {
        return array_values(array_unique([...self::FIELDS, ...$this->types->get($type)->fields()]));
    }

    /**
     * The product a request of the type may be for, or null.
     *
     * @throws InvalidArgumentException when the type is not registered
     */
    public function product(string $type, int $productId, string $locale): ?InquiryProduct
    {
        return $this->types->get($type)->product($productId, $locale);
    }

    /**
     * Validation rules of a request of the type: the shared ones, replaced
     * and extended by the type's.
     *
     * @return array<string, array{label: string, rules: string}>
     *
     * @throws InvalidArgumentException when the type is not registered
     */
    public function rules(string $type, ?InquiryProduct $product = null): array
    {
        return [...$this->sharedRules(), ...$this->types->get($type)->rules($product)];
    }

    /**
     * Sends a request of the type.
     *
     * @param array<string, mixed> $input  the fields() of the type
     * @param list<string>         $photos readable uploaded files, at most Inquiries::$maxPhotos
     *
     * @throws InquiryException         when the input is refused (translated messages per field)
     * @throws InvalidArgumentException when the type is not registered
     */
    public function submit(string $type, array $input, array $photos, ?int $userId, ?string $ipAddress, string $locale): Inquiry
    {
        $requestType = $this->types->get($type);
        $locale      = self::locale($locale);
        $clean       = $requestType->prepare(self::clean($input, $this->fields($type)));
        $product     = null;

        if ($clean['product_id'] !== '') {
            $product = ctype_digit($clean['product_id']) ? $requestType->product((int) $clean['product_id'], $locale) : null;

            if (! $product instanceof InquiryProduct) {
                throw InquiryException::withErrors(['product_id' => $requestType->text('errors.product')]);
            }
        }

        $validation = service('validation', null, false);

        if (! $validation->setRules($this->rules($type, $product))->run($clean)) {
            throw InquiryException::withErrors($validation->getErrors());
        }

        if ($requestType->requiresProduct() && ! $product instanceof InquiryProduct) {
            throw InquiryException::withErrors(['product_id' => $requestType->text('errors.product')]);
        }

        $variant = $this->variant($requestType, $product, $clean['variant_id']);
        $kept    = $variant ?? ($product instanceof InquiryProduct && count($product->variants) === 1 ? $product->variants[0] : null);
        $details = $requestType->details($clean, $product);

        return $this->create([
            'type'          => $requestType->key(),
            'product_id'    => $product?->id,
            'product_name'  => $product instanceof InquiryProduct ? mb_substr($product->name, 0, 255) : null,
            'variant_id'    => $requestType->keepsVariant() ? $kept?->id : null,
            'variant_label' => $variant instanceof InquiryVariant ? mb_substr($variant->label, 0, 255) : null,
            'details'       => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $clean, $photos, $userId, $ipAddress, $locale);
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    private function sharedRules(): array
    {
        return [
            'product_id' => ['label' => 'Inquiries.fields.product', 'rules' => 'permit_empty|is_natural_no_zero'],
            'variant_id' => ['label' => 'Inquiries.fields.variant', 'rules' => 'permit_empty|is_natural_no_zero'],
            'quantity'   => ['label' => 'Inquiries.fields.quantity', 'rules' => 'required|is_natural_no_zero|less_than_equal_to[' . $this->config->maxQuantity . ']'],
            'note'       => ['label' => 'Inquiries.fields.note', 'rules' => 'permit_empty|max_length[5000]'],
            'name'       => ['label' => 'Inquiries.fields.name', 'rules' => 'required|max_length[191]'],
            'email'      => ['label' => 'Inquiries.fields.email', 'rules' => 'required|valid_email|max_length[254]'],
            'phone'      => ['label' => 'Inquiries.fields.phone', 'rules' => 'permit_empty|max_length[32]|regex_match[/^\+?[0-9 ()\/-]+$/]'],
        ];
    }

    /**
     * The chosen variant of a product with a choice; none for a product
     * without one.
     *
     * @throws InquiryException when a product with a choice gets none of its variants
     */
    private function variant(InquiryTypeInterface $type, ?InquiryProduct $product, string $variantId): ?InquiryVariant
    {
        if (! $product instanceof InquiryProduct || ! $product->hasChoice()) {
            return null;
        }

        $variant = ctype_digit($variantId) ? $product->variant((int) $variantId) : null;

        return $variant ?? throw InquiryException::withErrors(['variant_id' => $type->text('errors.variant')]);
    }

    /**
     * Stores the photos, numbers and inserts the request, then queues the
     * confirmation and the seller's notification.
     *
     * @param array<string, mixed>  $row    the type's columns
     * @param array<string, string> $clean  the validated form (quantity, note, contact)
     * @param list<string>          $photos readable uploaded files
     *
     * @throws InquiryException
     */
    private function create(array $row, array $clean, array $photos, ?int $userId, ?string $ipAddress, string $locale): Inquiry
    {
        // A photo refused without decoding it costs nothing and is not counted
        $this->photos->checkAll($photos);

        $budgets = $this->budgets($userId, mb_strtolower($clean['email']));
        $this->checkBudget($budgets);

        try {
            $stored = $this->photos->storeAll($photos);
        } catch (Throwable $e) {
            $this->countFailedAttempt($budgets);

            throw $e;
        }

        try {
            $id = $this->transaction($this->db, function () use ($row, $clean, $stored, $userId, $ipAddress, $locale): int {
                $now = Time::now();
                $id  = $this->inquiries->insert([
                    'public_id' => (new Uuid())->ulid()->toBase32(),
                    'number'    => (new InquiryNumberGenerator($this->db))->next($now),
                    'status'    => InquiryStatus::New->value,
                    ...$row,
                    'quantity'     => (int) $clean['quantity'],
                    'note'         => $clean['note'] === '' ? null : $clean['note'],
                    'photos'       => $stored === [] ? null : json_encode($stored, JSON_THROW_ON_ERROR),
                    'name'         => $clean['name'],
                    'email'        => mb_strtolower($clean['email']),
                    'phone'        => $clean['phone'] === '' ? null : $clean['phone'],
                    'user_id'      => $userId,
                    'locale'       => $locale,
                    'ip_address'   => $ipAddress,
                    'submitted_at' => $now->toDateTimeString(),
                ]);

                if ($id === false) {
                    throw InquiryException::withErrors($this->inquiries->errors());
                }

                return (int) $id;
            });
        } catch (Throwable $e) {
            $this->photos->deleteAll($stored);
            $this->countFailedAttempt($budgets);

            throw $e;
        }

        $inquiry = $this->inquiries->find($id);
        assert($inquiry instanceof Inquiry);

        $this->mailer->queue($inquiry->id, InquiryMailer::RECEIVED);
        $this->mailer->queue($inquiry->id, InquiryMailer::SELLER);

        Events::trigger('inquiry.submitted', $inquiry);

        return $inquiry;
    }

    /**
     * The budgets a request of this visitor counts against, each with its
     * limit, the stored requests it counts and the window in seconds
     * (Inquiries::$anonymousPerHour, $anonymousPerDay, $perEmailPerDay);
     * the ones turned off are left out.
     *
     * @return list<array{key: string, limit: int, where: array<string, mixed>, seconds: int}>
     */
    private function budgets(?int $userId, string $email): array
    {
        $budgets = [
            ['email-' . hash('xxh128', $email), $this->config->perEmailPerDay, ['email' => $email], DAY],
        ];

        if ($userId === null) {
            $budgets[] = ['anonymous-hour', $this->config->anonymousPerHour, ['user_id' => null], HOUR];
            $budgets[] = ['anonymous-day', $this->config->anonymousPerDay, ['user_id' => null], DAY];
        }

        $active = [];

        foreach ($budgets as [$key, $limit, $where, $seconds]) {
            if ($limit !== null) {
                $active[] = ['key' => 'inquiry-failed-' . $key, 'limit' => $limit, 'where' => $where, 'seconds' => $seconds];
            }
        }

        return $active;
    }

    /**
     * Refuses a request over a budget, with one neutral message, before
     * any photo is decoded or e-mail queued. A budget counts the stored
     * requests (in the database) and the attempts that failed after this
     * check: a photo that passed checkAll() but could not be decoded, or a
     * request that could not be stored (in the cache, for the same window).
     * The cache counter is best effort: it is not atomic, and when the
     * cache is unavailable or cleared only the stored requests count.
     *
     * @param list<array{key: string, limit: int, where: array<string, mixed>, seconds: int}> $budgets
     *
     * @throws InquiryException
     */
    private function checkBudget(array $budgets): void
    {
        $now = Time::now();

        foreach ($budgets as $budget) {
            $count = $this->db->table('inquiries')
                ->where($budget['where'])
                ->where('submitted_at >=', $now->subSeconds($budget['seconds'])->toDateTimeString())
                ->countAllResults();

            if ($count + $this->failedAttempts($budget['key'])[0] >= $budget['limit']) {
                throw InquiryException::forKey('form', 'busy');
            }
        }
    }

    /**
     * Counts a request that passed checkBudget() but was not stored.
     *
     * @param list<array{key: string, limit: int, where: array<string, mixed>, seconds: int}> $budgets
     */
    private function countFailedAttempt(array $budgets): void
    {
        $now = Time::now()->getTimestamp();

        foreach ($budgets as $budget) {
            [$count, $until] = $this->failedAttempts($budget['key']);
            $until           = $count === 0 ? $now + $budget['seconds'] : $until;

            service('cache')->save($budget['key'], [$count + 1, $until], max(1, $until - $now));
        }
    }

    /**
     * Failed attempts of a budget and when they stop counting.
     *
     * @return array{int, int}
     */
    private function failedAttempts(string $key): array
    {
        $value = service('cache')->get($key);

        return is_array($value) && is_int($value[0] ?? null) && is_int($value[1] ?? null) && $value[1] > Time::now()->getTimestamp() ? [$value[0], $value[1]] : [0, 0];
    }

    private static function locale(string $locale): string
    {
        return in_array($locale, config('App')->supportedLocales, true) ? $locale : config('App')->defaultLocale;
    }

    /**
     * Trimmed strings for the given fields; anything else is dropped.
     *
     * @param array<string, mixed> $input
     * @param list<string>         $fields
     *
     * @return array<string, string>
     */
    private static function clean(array $input, array $fields): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $value         = $input[$field] ?? '';
            $clean[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $clean;
    }
}
