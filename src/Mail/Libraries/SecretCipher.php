<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Libraries;

use CodeIgniter\Encryption\EncrypterInterface;
use CodeIgniter\Encryption\Exceptions\EncryptionException;

/**
 * Encrypts a secret (an SMTP password) at rest with the app's encryption
 * key (CI4 Encryption, `encryption.key` in .env), stored base64-encoded. A
 * copy of the database alone does not reveal it.
 *
 * @internal
 */
final class SecretCipher
{
    public function __construct(private ?EncrypterInterface $encrypter = null)
    {
    }

    /**
     * Whether the app has an encryption key, so secrets can be stored.
     */
    public static function available(): bool
    {
        return config('Encryption')->key !== '';
    }

    /**
     * @throws EncryptionException without an encryption key
     */
    public function encrypt(string $secret): string
    {
        return base64_encode($this->encrypter()->encrypt($secret));
    }

    /**
     * The secret, or an empty string when there is none or it cannot be
     * decrypted (e.g. after the key changed).
     */
    public function decrypt(string $stored): string
    {
        if ($stored === '') {
            return '';
        }

        $binary = base64_decode($stored, true);

        if ($binary === false) {
            return '';
        }

        try {
            return (string) $this->encrypter()->decrypt($binary);
        } catch (EncryptionException $e) {
            log_message('error', 'A stored mail secret could not be decrypted: {message}', ['message' => $e->getMessage()]);

            return '';
        }
    }

    private function encrypter(): EncrypterInterface
    {
        return $this->encrypter ??= service('encrypter');
    }
}
