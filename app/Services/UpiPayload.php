<?php
declare(strict_types=1);

namespace SchoolFeeReceipt\Services;

use InvalidArgumentException;

/**
 * UPI payload generation only — same rules as php-upi-payload:
 * parameter order pa, pn, am, cu, tn, tr; RFC 3986 encoding;
 * cu=INR emitted only when an amount is present.
 * This never confirms that a payment happened.
 */
final class UpiPayload
{
    public static function isValidVpa(string $vpa): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,63}@[A-Za-z][A-Za-z0-9]{1,63}$/', trim($vpa));
    }

    public static function normaliseVpa(string $vpa): string
    {
        $vpa = trim($vpa);
        if (!self::isValidVpa($vpa)) {
            throw new InvalidArgumentException('Invalid UPI VPA format. Expected something like "schoolfees@okbank".');
        }
        [$local, $handle] = explode('@', $vpa, 2);
        return $local . '@' . strtolower($handle);
    }

    public static function build(string $vpa, ?string $payeeName, ?int $amountPaise, ?string $note = null, ?string $reference = null): string
    {
        $params = ['pa' => self::normaliseVpa($vpa)];
        if ($payeeName !== null && trim($payeeName) !== '') {
            $params['pn'] = trim($payeeName);
        }
        if ($amountPaise !== null) {
            if ($amountPaise <= 0) {
                throw new InvalidArgumentException('UPI amount must be greater than zero.');
            }
            $params['am'] = intdiv($amountPaise, 100) . '.' . str_pad((string) ($amountPaise % 100), 2, '0', STR_PAD_LEFT);
            $params['cu'] = 'INR';
        }
        if ($note !== null && trim($note) !== '') {
            $params['tn'] = trim($note);
        }
        if ($reference !== null && trim($reference) !== '') {
            $params['tr'] = trim($reference);
        }
        $query = implode('&', array_map(
            static fn (string $k, string $v): string => $k . '=' . rawurlencode($v),
            array_keys($params),
            array_values($params)
        ));
        return 'upi://pay?' . $query;
    }
}
