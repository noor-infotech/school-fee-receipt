<?php
declare(strict_types=1);

namespace SchoolFeeReceipt\Services;

use InvalidArgumentException;

/**
 * Builds a wa.me click-to-chat link the operator taps manually.
 * No WhatsApp automation, no bulk sending, no API.
 */
final class WhatsAppLink
{
    /** Normalise an Indian mobile to 91XXXXXXXXXX. Mobiles start 6-9. */
    public static function normaliseIndiaPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/^[6-9]\d{9}$/', $digits)) {
            throw new InvalidArgumentException('Enter a valid 10-digit Indian mobile number (starting 6-9).');
        }
        return '91' . $digits;
    }

    public static function isValidIndiaPhone(string $phone): bool
    {
        try {
            self::normaliseIndiaPhone($phone);
            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public static function build(string $phone, string $message): string
    {
        return 'https://wa.me/' . self::normaliseIndiaPhone($phone) . '?text=' . rawurlencode($message);
    }
}
