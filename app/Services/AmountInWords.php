<?php
declare(strict_types=1);

namespace SchoolFeeReceipt\Services;

use InvalidArgumentException;

/** Indian system amount-in-words: thousand, lakh, crore. Input is paise. */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function fromPaise(int $paise): string
    {
        if ($paise < 0) {
            throw new InvalidArgumentException('Amount cannot be negative.');
        }
        $rupees = intdiv($paise, 100);
        $p = $paise % 100;
        $words = self::rupeesToWords($rupees) . ' Rupee' . ($rupees === 1 ? '' : 's');
        if ($p > 0) {
            $words .= ' and ' . self::twoDigits($p) . ' Paise';
        }
        return $words . ' Only';
    }

    private static function rupeesToWords(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }
        $parts = [];
        $crore = intdiv($n, 10000000);
        $n %= 10000000;
        $lakh = intdiv($n, 100000);
        $n %= 100000;
        $thousand = intdiv($n, 1000);
        $n %= 1000;
        $hundred = intdiv($n, 100);
        $rest = $n % 100;

        if ($crore > 0) {
            // Crore part itself may exceed 99 (e.g. 123 crore); recurse.
            $parts[] = self::rupeesToWords($crore) . ' Crore';
        }
        if ($lakh > 0) {
            $parts[] = self::twoDigits($lakh) . ' Lakh';
        }
        if ($thousand > 0) {
            $parts[] = self::twoDigits($thousand) . ' Thousand';
        }
        if ($hundred > 0) {
            $parts[] = self::ONES[$hundred] . ' Hundred';
        }
        if ($rest > 0) {
            $parts[] = self::twoDigits($rest);
        }
        return implode(' ', $parts);
    }

    private static function twoDigits(int $n): string
    {
        if ($n < 20) {
            return self::ONES[$n];
        }
        $t = self::TENS[intdiv($n, 10)];
        $o = $n % 10;
        return $o === 0 ? $t : $t . ' ' . self::ONES[$o];
    }
}
