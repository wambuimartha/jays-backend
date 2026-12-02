<?php

namespace App\Services\WhatsApp;

class PhoneNormalizer
{
    /**
     * Normalise Kenyan phone numbers to 2547XXXXXXXX / 2541XXXXXXXX, or null if invalid.
     */
    public static function normalizeKenya(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);
        if (!$digits) {
            return null;
        }

        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            $local = substr($digits, 3);
            return (str_starts_with($local, '7') || str_starts_with($local, '1')) ? $digits : null;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $local = substr($digits, 1);
            return (str_starts_with($local, '7') || str_starts_with($local, '1')) ? '254' . $local : null;
        }

        if (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '1'))) {
            return '254' . $digits;
        }

        return null;
    }
}
