<?php
declare(strict_types=1);

namespace SchoolFeeReceipt\Services;

use InvalidArgumentException;

/** Money is always integer paise internally. Never float. */
final class Money
{
    /** Parse "1500", "1500.5", "1500.50" to paise. Rejects commas/signs/>2dp. */
    public static function parseToPaise(string $input, bool $allowZero = false): int
    {
        $input = trim($input);
        if (!preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $input, $m)) {
            throw new InvalidArgumentException('Amount must be a number with at most two decimal places, e.g. 1500.50');
        }
        $paise = ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        if (!$allowZero && $paise <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }
        return $paise;
    }

    /** Empty string => null (for optional amounts); otherwise parse. */
    public static function parseOptionalToPaise(string $input): ?int
    {
        return trim($input) === '' ? null : self::parseToPaise($input);
    }

    /** Indian digit grouping: 123456789 paise => "12,34,567.89" */
    public static function format(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);
        $rupees = (string) intdiv($paise, 100);
        $p = str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
        if (strlen($rupees) > 3) {
            $last3 = substr($rupees, -3);
            $rest = substr($rupees, 0, -3);
            $parts = [];
            while (strlen($rest) > 2) {
                array_unshift($parts, substr($rest, -2));
                $rest = substr($rest, 0, -2);
            }
            array_unshift($parts, $rest);
            $rupees = implode(',', $parts) . ',' . $last3;
        }
        return $sign . $rupees . '.' . $p;
    }

    public static function formatRupees(int $paise): string
    {
        return '₹' . self::format($paise);
    }
}
