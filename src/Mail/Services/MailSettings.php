<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use Config\Email as EmailConfig;
use IgniterShop\Mail\Config\Mail as MailConfig;
use IgniterShop\Mail\Contracts\MailProviderInterface;
use IgniterShop\Mail\Drivers\EnvProvider;
use IgniterShop\Mail\Libraries\SecretCipher;
use Throwable;
use UnexpectedValueException;

/**
 * The mail settings stored by codeigniter4/settings under `Mail`
 * (IgniterShop\Mail\Config\Mail holds the defaults), and the Config\Email
 * values they lead to. The password is stored encrypted and never read
 * back into a form.
 *
 * @internal
 */
final readonly class MailSettings
{
    /**
     * Sender fields, offered for every provider.
     *
     * @var list<string>
     */
    public const array SENDER_FIELDS = ['fromEmail', 'fromName', 'replyTo'];

    /**
     * What the audit log shows instead of a password.
     */
    public const string MASK = '********';

    private Settings $settings;
    private SecretCipher $cipher;

    public function __construct(?Settings $settings = null, ?SecretCipher $cipher = null)
    {
        $this->settings = $settings ?? service('settings');
        $this->cipher   = $cipher ?? new SecretCipher();
    }

    /**
     * Config\Email values from the stored settings for
     * Config\Services::email(), or none when they cannot be read (no
     * database yet): mail then goes out as .env says.
     *
     * @return array<string, mixed>
     */
    public static function safeEmailConfig(): array
    {
        try {
            return (new self())->emailConfig();
        } catch (Throwable $e) {
            log_message('error', 'Mail settings could not be read, using Config\Email: {message}', ['message' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * The registered providers by id.
     *
     * @return array<string, MailProviderInterface>
     */
    public function providers(): array
    {
        $providers = [];

        foreach (config(MailConfig::class)->providers as $id => $class) {
            $provider = new $class();

            if (! $provider instanceof MailProviderInterface) {
                throw new UnexpectedValueException('Mail provider ' . $id . ' must implement ' . MailProviderInterface::class . '.');
            }

            $providers[$id] = $provider;
        }

        return $providers;
    }

    /**
     * The id of the provider in use; an unknown stored id falls back to
     * `env`.
     */
    public function providerId(): string
    {
        $id = (string) $this->settings->get('Mail.provider');

        return array_key_exists($id, config(MailConfig::class)->providers) ? $id : 'env';
    }

    public function provider(?string $id = null): MailProviderInterface
    {
        $providers = $this->providers();

        return $providers[$id ?? $this->providerId()] ?? $providers['env'] ?? new EnvProvider();
    }

    /**
     * The stored values for the admin form. The password is never
     * included; `hasPassword` says whether one is stored.
     *
     * @return array<string, bool|int|string>
     */
    public function formValues(): array
    {
        $values = ['provider' => $this->providerId()];

        foreach ([...MailProviderInterface::FIELDS, ...self::SENDER_FIELDS] as $field) {
            if ($field !== 'password') {
                $values[$field] = $this->string($field);
            }
        }

        $values['hasPassword'] = $this->string('password') !== '';

        return $values;
    }

    /**
     * Validation rules for normalize()d input with the given provider.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(string $providerId): array
    {
        $rules = [
            'provider'  => 'required|in_list[' . implode(',', array_keys(config(MailConfig::class)->providers)) . ']',
            'fromEmail' => 'permit_empty|valid_email|max_length[191]',
            'fromName'  => 'permit_empty|max_length[100]',
            'replyTo'   => 'permit_empty|valid_email|max_length[191]',
            ...$this->provider($providerId)->rules(),
        ];

        $labelled = [];

        foreach ($rules as $field => $rule) {
            $labelled[$field] = ['label' => lang('Mail.fields.' . $field), 'rules' => $rule];
        }

        return $labelled;
    }

    /**
     * Submitted values, trimmed. The password is left as typed.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function normalize(array $input): array
    {
        $values = [];

        foreach (['provider', ...MailProviderInterface::FIELDS, ...self::SENDER_FIELDS] as $field) {
            $value          = $input[$field] ?? '';
            $value          = is_scalar($value) ? (string) $value : '';
            $values[$field] = $field === 'password' ? $value : trim($value);
        }

        $values['heloHostname'] = strtolower($values['heloHostname']);
        $values['host']         = strtolower($values['host']);

        return $values;
    }

    /**
     * Stores the provider, its connection fields and the sender. Fields the
     * provider does not use keep their stored value, so switching back
     * restores them. A typed password replaces the stored one; an empty one
     * keeps it, unless $forgetPassword. Triggers `settings.saved` ('Mail',
     * before, after) for the audit log, with the password masked.
     *
     * @param array<string, string> $values normalize()d and validated
     */
    public function save(array $values, bool $forgetPassword = false): void
    {
        $before   = $this->auditValues();
        $provider = $this->provider($values['provider']);

        $this->settings->set('Mail.provider', $values['provider']);

        foreach ($provider->fields() as $field) {
            if ($field === 'password') {
                continue;
            }

            $this->store($field, $field === 'port' ? (string) (int) $values[$field] : $values[$field]);
        }

        foreach (self::SENDER_FIELDS as $field) {
            $this->store($field, $values[$field]);
        }

        if (in_array('password', $provider->fields(), true)) {
            if ($values['password'] !== '') {
                $this->settings->set('Mail.password', $this->cipher->encrypt($values['password']));
            } elseif ($forgetPassword) {
                $this->settings->forget('Mail.password');
            }
        }

        Events::trigger('settings.saved', 'Mail', $before, $this->auditValues());
    }

    /**
     * Config\Email values for the provider in use, plus the sender and the
     * Reply-To. The sender name falls back to Config\Email, then to the
     * shop name.
     *
     * @return array<string, mixed>
     */
    public function emailConfig(): array
    {
        $config = $this->provider()->emailConfig($this->connection());
        $email  = config(EmailConfig::class);

        $fromEmail = $this->string('fromEmail');
        $fromName  = $this->string('fromName');

        $config['fromEmail']    = $fromEmail !== '' ? $fromEmail : $email->fromEmail;
        $config['fromName']     = $fromName !== '' ? $fromName : ($email->fromName !== '' ? $email->fromName : (string) setting('Shop.name'));
        $config['replyToEmail'] = $this->string('replyTo');

        return $config;
    }

    /**
     * The connection values a provider builds its config from, with the
     * password decrypted.
     *
     * @return array{host: string, port: int, encryption: string, username: string, password: string, heloHostname: string, timeout: int}
     */
    public function connection(): array
    {
        return [
            'host'         => $this->string('host'),
            'port'         => (int) $this->string('port'),
            'encryption'   => $this->string('encryption'),
            'username'     => $this->string('username'),
            'password'     => $this->cipher->decrypt($this->string('password')),
            'heloHostname' => $this->string('heloHostname'),
            'timeout'      => (int) config(MailConfig::class)->timeout,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function auditValues(): array
    {
        $values = ['provider' => $this->providerId()];

        foreach ([...MailProviderInterface::FIELDS, ...self::SENDER_FIELDS] as $field) {
            $values[$field] = $this->string($field);
        }

        $values['password'] = $values['password'] === '' ? '' : self::MASK;

        return $values;
    }

    private function store(string $field, string $value): void
    {
        if ($value === '') {
            $this->settings->forget('Mail.' . $field);
        } else {
            $this->settings->set('Mail.' . $field, $value);
        }
    }

    private function string(string $field): string
    {
        $value = $this->settings->get('Mail.' . $field);

        return is_scalar($value) ? (string) $value : '';
    }
}
