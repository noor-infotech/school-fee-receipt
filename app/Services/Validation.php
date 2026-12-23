<?php
declare(strict_types=1);

namespace SchoolFeeReceipt\Services;

use DateTimeImmutable;
use InvalidArgumentException;

final class Validation
{
    public const MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'cheque' => 'Cheque', 'other' => 'Other'];

    public static function requiredText(string $value, string $label, int $maxLength = 190): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException($label . ' is required.');
        }
        if (mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException($label . ' is too long (max ' . $maxLength . ' characters).');
        }
        return $value;
    }

    public static function optionalText(string $value, string $label, int $maxLength = 500): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException($label . ' is too long (max ' . $maxLength . ' characters).');
        }
        return $value;
    }

    public static function date(string $value, string $label = 'Date'): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($date === false || $date->format('Y-m-d') !== trim($value)) {
            throw new InvalidArgumentException($label . ' must be a valid date (YYYY-MM-DD).');
        }
        return $date;
    }

    public static function mode(string $value): string
    {
        if (!isset(self::MODES[$value])) {
            throw new InvalidArgumentException('Payment mode must be Cash, UPI, Cheque or Other.');
        }
        return $value;
    }

    /** Discount must not exceed the subtotal, and the total must stay positive. */
    public static function checkTotals(int $subtotalPaise, int $discountPaise): int
    {
        if ($subtotalPaise <= 0) {
            throw new InvalidArgumentException('Add at least one fee line with an amount greater than zero.');
        }
        if ($discountPaise < 0 || $discountPaise > $subtotalPaise) {
            throw new InvalidArgumentException('Discount cannot be more than the total of fee lines.');
        }
        $total = $subtotalPaise - $discountPaise;
        if ($total <= 0) {
            throw new InvalidArgumentException('Receipt total after discount must be greater than zero.');
        }
        return $total;
    }
}
