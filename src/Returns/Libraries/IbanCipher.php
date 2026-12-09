<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use CodeIgniter\Encryption\EncrypterInterface;
use CodeIgniter\Encryption\Exceptions\EncryptionException;
use IgniterShop\Settings\Validation\SettingsRules;

/**
 * Encrypts the refund IBAN at rest with the app's encryption key
 * (CI4 Encryption, `encryption.key`), stored base64-encoded.
 *
 * @internal
 */
final readonly class IbanCipher
{
    private EncrypterInterface $encrypter;

    public function __construct(?EncrypterInterface $encrypter = null)
    {
        $this->encrypter = $encrypter ?? service('encrypter');
    }

    public function encrypt(string $iban): string
    {
        return base64_encode($this->encrypter->encrypt(SettingsRules::compact($iban)));
    }

    /**
     * The IBAN in groups of four, or null when there is none or it cannot
     * be decrypted (e.g. after the key changed).
     */
    public function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        $binary = base64_decode($stored, true);

        if ($binary === false) {
            return null;
        }

        try {
            return SettingsRules::formatIban((string) $this->encrypter->decrypt($binary));
        } catch (EncryptionException $e) {
            log_message('error', 'Refund IBAN could not be decrypted: {message}', ['message' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Country, check digits and the last four characters, for e-mails:
     * "DE89 **** 3000".
     */
    public static function mask(string $iban): string
    {
        $compact = SettingsRules::compact($iban);

        return substr($compact, 0, 4) . ' **** ' . substr($compact, -4);
    }
}
