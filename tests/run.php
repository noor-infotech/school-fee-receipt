<?php
declare(strict_types=1);

// Zero-dependency test runner: php tests/run.php
// Covers pure services only. DB-backed flows need MySQL and are not
// covered here (stated plainly rather than faked).

require dirname(__DIR__) . '/app/bootstrap.php';

use SchoolFeeReceipt\Services\AmountInWords;
use SchoolFeeReceipt\Services\Money;
use SchoolFeeReceipt\Services\ReceiptNumber;
use SchoolFeeReceipt\Services\UpiPayload;
use SchoolFeeReceipt\Services\Validation;
use SchoolFeeReceipt\Services\WhatsAppLink;

$passed = 0;
$failed = 0;

function check(string $name, mixed $actual, mixed $expected): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "PASS {$name}\n";
    } else {
        $failed++;
        echo "FAIL {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
    }
}

function checkThrows(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $failed++;
        echo "FAIL {$name}: expected exception, none thrown\n";
    } catch (Throwable) {
        $passed++;
        echo "PASS {$name}\n";
    }
}

/* Receipt numbering / FY boundary (Apr-Mar) */
check('FY on 31 Mar 2026', ReceiptNumber::fyLabel(new DateTimeImmutable('2026-03-31')), '25-26');
check('FY on 1 Apr 2026', ReceiptNumber::fyLabel(new DateTimeImmutable('2026-04-01')), '26-27');
check('FY in Dec 2026', ReceiptNumber::fyLabel(new DateTimeImmutable('2026-12-23')), '26-27');
check('FY in Jan 2027', ReceiptNumber::fyLabel(new DateTimeImmutable('2027-01-15')), '26-27');
check('Receipt number format', ReceiptNumber::format('SFR', '26-27', 1), 'SFR/26-27/0001');
check('Receipt number pads to 4, grows beyond', ReceiptNumber::format('sfr', '26-27', 12345), 'SFR/26-27/12345');
check('Receipt number for 31 Mar', ReceiptNumber::forDate('SFR', new DateTimeImmutable('2026-03-31'), 9), 'SFR/25-26/0009');
check('Receipt number for 1 Apr resets FY segment', ReceiptNumber::forDate('SFR', new DateTimeImmutable('2026-04-01'), 1), 'SFR/26-27/0001');
checkThrows('Bad prefix rejected', fn () => ReceiptNumber::format('SFR/1', '26-27', 1));
checkThrows('Sequence 0 rejected', fn () => ReceiptNumber::format('SFR', '26-27', 0));

/* Money parse / format (integer paise) */
check('Parse 1500', Money::parseToPaise('1500'), 150000);
check('Parse 1500.5', Money::parseToPaise('1500.5'), 150050);
check('Parse 1500.50', Money::parseToPaise('1500.50'), 150050);
check('Parse 0.01', Money::parseToPaise('0.01'), 1);
check('Parse zero allowed for discount', Money::parseToPaise('0', true), 0);
checkThrows('Parse zero rejected by default', fn () => Money::parseToPaise('0'));
checkThrows('Parse commas rejected', fn () => Money::parseToPaise('1,500'));
checkThrows('Parse 3 decimals rejected', fn () => Money::parseToPaise('10.999'));
checkThrows('Parse negative rejected', fn () => Money::parseToPaise('-5'));
checkThrows('Parse junk rejected', fn () => Money::parseToPaise('abc'));
check('Optional empty is null', Money::parseOptionalToPaise('  '), null);
check('Format Indian grouping', Money::format(123456789), '12,34,567.89');
check('Format small', Money::format(150050), '1,500.50');
check('Format rupees symbol', Money::formatRupees(200000), '₹2,000.00');

/* Amount in words (Indian lakh/crore) */
check('Words zero', AmountInWords::fromPaise(0), 'Zero Rupees Only');
check('Words one rupee', AmountInWords::fromPaise(100), 'One Rupee Only');
check('Words with paise', AmountInWords::fromPaise(150050), 'One Thousand Five Hundred Rupees and Fifty Paise Only');
check('Words lakh', AmountInWords::fromPaise(10000000), 'One Lakh Rupees Only');
check('Words 12,34,567', AmountInWords::fromPaise(123456700), 'Twelve Lakh Thirty Four Thousand Five Hundred Sixty Seven Rupees Only');
check('Words crore', AmountInWords::fromPaise(1000000000), 'One Crore Rupees Only');
check('Words 2.5 crore', AmountInWords::fromPaise(2500000000), 'Two Crore Fifty Lakh Rupees Only');
checkThrows('Words negative rejected', fn () => AmountInWords::fromPaise(-100));

/* UPI payload (php-upi-payload rules) */
check(
    'UPI payload exact string',
    UpiPayload::build('sunriseschool@okhdfcbank', 'Sunrise Public School', 50000, 'Balance against receipt SFR/26-27/0002', 'SFR-26-27-0002'),
    'upi://pay?pa=sunriseschool%40okhdfcbank&pn=Sunrise%20Public%20School&am=500.00&cu=INR&tn=Balance%20against%20receipt%20SFR%2F26-27%2F0002&tr=SFR-26-27-0002'
);
check('UPI no amount => no am/cu', UpiPayload::build('school@okbank', null, null), 'upi://pay?pa=school%40okbank');
check('UPI handle lowercased', UpiPayload::normaliseVpa('SchoolFees@OKHDFCBANK'), 'SchoolFees@okhdfcbank');
check('VPA valid', UpiPayload::isValidVpa('sunriseschool@okhdfcbank'), true);
check('VPA invalid no @', UpiPayload::isValidVpa('sunriseschool'), false);
checkThrows('UPI invalid VPA rejected', fn () => UpiPayload::build('not a vpa', null, 100));
checkThrows('UPI zero amount rejected', fn () => UpiPayload::build('school@okbank', null, 0));
checkThrows('UPI negative amount rejected', fn () => UpiPayload::build('school@okbank', null, -500));

/* WhatsApp link / India phone */
check('Phone plain 10-digit', WhatsAppLink::normaliseIndiaPhone('9876543210'), '919876543210');
check('Phone +91 spaced', WhatsAppLink::normaliseIndiaPhone('+91 98765 43210'), '919876543210');
check('Phone leading 0', WhatsAppLink::normaliseIndiaPhone('09876543210'), '919876543210');
checkThrows('Phone starting 5 rejected', fn () => WhatsAppLink::normaliseIndiaPhone('5876543210'));
checkThrows('Phone too short rejected', fn () => WhatsAppLink::normaliseIndiaPhone('98765'));
check(
    'WhatsApp link encoding',
    WhatsAppLink::build('9876543210', 'Fee due ₹500 & thanks'),
    'https://wa.me/919876543210?text=Fee%20due%20%E2%82%B9500%20%26%20thanks'
);

/* Validation */
check('Mode cash ok', Validation::mode('cash'), 'cash');
checkThrows('Mode card rejected (label set is fixed)', fn () => Validation::mode('card'));
check('Totals with discount', Validation::checkTotals(210000, 10000), 200000);
checkThrows('Discount over subtotal rejected', fn () => Validation::checkTotals(10000, 10001));
checkThrows('Zero total rejected', fn () => Validation::checkTotals(10000, 10000));
check('Valid date', Validation::date('2026-06-05')->format('Y-m-d'), '2026-06-05');
checkThrows('Invalid date 31 Feb rejected', fn () => Validation::date('2026-02-31'));
checkThrows('Empty required text rejected', fn () => Validation::requiredText('  ', 'Name'));
check('Optional empty text is null', Validation::optionalText('', 'Note'), null);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
