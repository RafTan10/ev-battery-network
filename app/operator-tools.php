<?php
declare(strict_types=1);

// Shared helpers for shop details (#5) and the operator pages (#13, #14, #18, #19).
// Load after app/auth.php so that the session is already started.

const SERVICE_DELIVERY = 1;
const SERVICE_CHARGING = 2;
const SERVICE_REPAIR = 3;
const SERVICE_SWAP = 4;
const MAX_UNSIGNED_INT = 4294967295;

// PHP picks the time and binds it to SQL, so results do not depend on the
// time zone setting of PHP or the MySQL server.
function dhakaNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka'));
}

function sqlTime(DateTimeImmutable $time): string
{
    return $time->setTimezone(new DateTimeZone('Asia/Dhaka'))->format('Y-m-d H:i:s');
}

// Show a stored DATETIME (already Dhaka time) as 18 Dec 2026, 14:05.
function showTime(?string $value): string
{
    return $value === null ? '' : date('j M Y, H:i', strtotime($value));
}

// "1 battery", "2 batteries".
function countOf($count, string $one, string $many): string
{
    return (int) $count . ' ' . ((int) $count === 1 ? $one : $many);
}

// Format an exact DECIMAL string as BDT without converting it to a float.
function bdt(?string $amount): string
{
    if ($amount === null) {
        return '';
    }
    [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');
    $whole = ltrim($whole, '0') ?: '0';
    $grouped = strrev(implode(',', str_split(strrev($whole), 3)));
    return 'BDT ' . $grouped . '.' . str_pad(substr($fraction, 0, 2), 2, '0');
}

// A positive whole number that fits INT UNSIGNED, or null.
function positiveId($value): ?int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', $value) || (int) $value > MAX_UNSIGNED_INT) {
        return null;
    }
    return (int) $value;
}

// A nonnegative amount that fits DECIMAL(12,2), returned as an exact string.
function moneyValue(string $value): ?string
{
    $value = trim($value);
    if (!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', $value, $match)) {
        return null;
    }
    return ((string) (int) $match[1]) . '.' . str_pad($match[2] ?? '', 2, '0');
}

// A nonnegative decimal with at most $wholeDigits digits before the point and
// two after, matching DECIMAL(n,2) columns. Returned as an exact string.
function decimalValue(string $value, int $wholeDigits): ?string
{
    $value = trim($value);
    if (!preg_match('/^([0-9]{1,' . $wholeDigits . '})(?:\.([0-9]{1,2}))?$/D', $value, $match)) {
        return null;
    }
    return ((string) (int) $match[1]) . '.' . str_pad($match[2] ?? '', 2, '0');
}

// Read and check posted battery specs (#16 local models, #24 official catalog).
// Decimal columns stay exact strings.
function batterySpecInput(): array
{
    $number = trim(preg_replace('/\s+/u', ' ', postValue('model_number')));
    if ($number === '' || mb_strlen($number, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Enter a model number of up to 100 characters.');
    }
    $chemistry = trim(preg_replace('/\s+/u', ' ', postValue('chemistry')));
    if ($chemistry === '' || mb_strlen($chemistry, 'UTF-8') > 80) {
        throw new InvalidArgumentException('Enter the chemistry, for example Lead-acid or Li-ion (up to 80 characters).');
    }
    $voltage = decimalValue(postValue('voltage_v'), 6);
    $capacity = decimalValue(postValue('capacity_ah'), 7);
    if ($voltage === null || $capacity === null || (float) $voltage <= 0 || (float) $capacity <= 0) {
        throw new InvalidArgumentException('Voltage and capacity must be positive numbers with at most two decimals.');
    }
    $price = decimalValue(postValue('list_price'), 10);
    if ($price === null) {
        throw new InvalidArgumentException('Enter a list price from 0.00 to 9999999999.99.');
    }
    $warranty = postValue('warranty_months');
    if (!ctype_digit($warranty) || (int) $warranty > 65535) {
        throw new InvalidArgumentException('Enter the warranty in whole months (0 or more).');
    }
    return ['model_number' => $number, 'chemistry' => $chemistry, 'voltage_v' => $voltage,
            'capacity_ah' => $capacity, 'list_price' => $price, 'warranty_months' => (int) $warranty];
}

// Order lines posted as qty[<battery_model_id>] = <units>. Blank or 0 lines
// are skipped. Returns [battery_model_id => units], at least one line.
function orderLinesInput(): array
{
    $posted = $_POST['qty'] ?? [];
    $lines = [];
    foreach (is_array($posted) ? $posted : [] as $modelId => $units) {
        $units = is_string($units) ? trim($units) : '';
        if ($units === '' || $units === '0') continue;
        $id = positiveId((string) $modelId);
        if ($id === null || !ctype_digit($units) || (int) $units > 99) {
            throw new InvalidArgumentException('Enter whole numbers from 0 to 99 for each battery.');
        }
        $lines[$id] = (int) $units;
    }
    if (!$lines) {
        throw new InvalidArgumentException('Choose at least one battery.');
    }
    return $lines;
}

const PAYMENT_METHODS = ['cash' => 'Cash', 'bKash' => 'bKash (dummy)', 'Nagad' => 'Nagad (dummy)'];

// Same rule as the account forms: 01XXXXXXXXX, or +880 followed by 1XXXXXXXXX.
function normalizePhone(string $phone): ?string
{
    $phone = preg_replace('/[\s-]+/', '', $phone);
    $phone = preg_replace('/^\+880/', '0', $phone);
    return preg_match('/^01[0-9]{9}$/D', $phone) ? $phone : null;
}

// Plates stay strings. Collapse spaces and uppercase Latin letters so that
// "dhaka metro ha 12" and "DHAKA METRO HA 12" are the same plate.
function normalizePlate(string $plate): ?string
{
    $plate = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $plate)), 'UTF-8');
    if ($plate === '' || mb_strlen($plate, 'UTF-8') > 40) {
        return null;
    }
    return $plate;
}

// One-time token for each rendered form. A refresh, a back-button resubmission
// or a second click sends a token that was already used and changes nothing.
function formOnceField(): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['form_once'][$token] = true;
    if (count($_SESSION['form_once']) > 200) {
        $_SESSION['form_once'] = array_slice($_SESSION['form_once'], -200, null, true);
    }
    return '<input type="hidden" name="form_once" value="' . $token . '">';
}

function useFormOnce(): bool
{
    $token = postValue('form_once');
    if ($token === '' || empty($_SESSION['form_once'][$token])) {
        return false;
    }
    unset($_SESSION['form_once'][$token]);
    return true;
}

// Standard POST start for the operator pages: CSRF first, then the one-time token.
function startOperatorPost(string $page): void
{
    checkCsrf();
    if (!useFormOnce()) {
        flash('notice', 'That form was already submitted. The current data is shown below.');
        redirectTo($page);
    }
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

// A verified shop row locked for the rest of the transaction. Every write
// resolves the shop from the session user, never from the form.
function lockVerifiedShop(int $operatorId): array
{
    $shop = operatorShop($operatorId, true);
    if ($shop['verification_status'] !== 'verified') {
        throw new InvalidArgumentException('An admin must verify your shop before you can use this page.');
    }
    return $shop;
}

function pendingShopPanel(): string
{
    return '<p class="panel">You can use this page after an admin verifies your shop and assigns its type.</p>';
}
