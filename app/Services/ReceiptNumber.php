<?php
declare(strict_types=1);

namespace SchoolFeeReceipt\Services;

use DateTimeImmutable;
use InvalidArgumentException;

/** Receipt number: PREFIX/FY/SEQ e.g. SFR/26-27/0001. Indian FY = 1 Apr to 31 Mar. */
final class ReceiptNumber
{
    public static function fyLabel(DateTimeImmutable $date): string
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');
        $startYear = $month >= 4 ? $year : $year - 1;
        return sprintf('%02d-%02d', $startYear % 100, ($startYear + 1) % 100);
    }

    public static function format(string $prefix, string $fyLabel, int $sequence): string
    {
        $prefix = trim($prefix);
        if ($prefix === '' || !preg_match('/^[A-Za-z0-9-]{1,12}$/', $prefix)) {
            throw new InvalidArgumentException('Receipt prefix must be 1-12 letters, digits or hyphens.');
        }
        if (!preg_match('/^\d{2}-\d{2}$/', $fyLabel)) {
            throw new InvalidArgumentException('Invalid financial-year label.');
        }
        if ($sequence < 1) {
            throw new InvalidArgumentException('Sequence must start at 1.');
        }
        return strtoupper($prefix) . '/' . $fyLabel . '/' . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public static function forDate(string $prefix, DateTimeImmutable $date, int $sequence): string
    {
        return self::format($prefix, self::fyLabel($date), $sequence);
    }
}
