<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Contracts;

/**
 * A way to send the shop's e-mail, chosen in Settings › E-mail. It says
 * which connection fields the admin form shows and turns the stored values
 * into Config\Email values. Register one in Config\Mail::$providers.
 */
interface MailProviderInterface
{
    public const array FIELDS = ['host', 'port', 'encryption', 'username', 'password', 'heloHostname'];

    /**
     * The name in the admin (already translated).
     */
    public function label(): string;

    /**
     * A short help text under the provider choice (already translated), or
     * an empty string.
     */
    public function description(): string;

    /**
     * The connection fields the admin form shows, from self::FIELDS.
     *
     * @return list<string>
     */
    public function fields(): array;

    /**
     * Validation rules of those fields (CI4 rule strings by field).
     *
     * @return array<string, string>
     */
    public function rules(): array;

    /**
     * Config\Email values for the stored settings. An empty array keeps
     * Config\Email as it is.
     *
     * @param array{host: string, port: int, encryption: string, username: string, password: string, heloHostname: string, timeout: int} $settings the password decrypted
     *
     * @return array<string, mixed>
     */
    public function emailConfig(array $settings): array;
}
