<?php

namespace App\Services;

class PhoneNumber
{
    /**
     * A Palestinian mobile number in any way that people write it.
     */
    public const string PATTERN = '/^(?:\+?97[02]|0)?(5[69]\d{7})$/';

    /**
     * The one way we save it, as people here know it: 0599123456. Any other text stays as it is.
     */
    public static function saved(?string $number): ?string
    {
        return $number === null ? null : preg_replace(self::PATTERN, '0$1', $number);
    }
}
