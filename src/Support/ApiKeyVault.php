<?php

namespace GradesCom\Bagisto\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Keeps the Grades.com API key encrypted (with the application key) in Bagisto's core_config table.
 */
final class ApiKeyVault
{
    public const PREFIX = 'grades-enc:';

    public static function isSealed(?string $stored): bool
    {
        return \is_string($stored) && str_starts_with($stored, self::PREFIX);
    }

    public static function seal(string $plain): string
    {
        return self::PREFIX . Crypt::encryptString(trim($plain));
    }

    /**
     * The key in plain text, or an empty string when there is none or it cannot be decrypted
     * (for example after the application key changed: the administrator pastes the key again).
     */
    public static function reveal(?string $stored): string
    {
        $stored = trim((string) $stored);

        if ($stored === '') {
            return '';
        }

        if (!self::isSealed($stored)) {
            return $stored;
        }

        try {
            return trim(Crypt::decryptString(substr($stored, \strlen(self::PREFIX))));
        } catch (DecryptException) {
            return '';
        }
    }
}
