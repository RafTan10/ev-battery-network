<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../app/queries/shops.php';

function jsonError(int $status, string $code, string $message): void
{
    http_response_code($status);
    echo json_encode(['error' => ['code' => $code, 'message' => $message]]);
    exit;
}

function coordinate($value, int $limit): float
{
    if (!is_string($value) || !is_numeric($value) || abs((float) $value) > $limit) {
        jsonError(400, 'invalid_input', 'Check the search parameters.');
    }
    return (float) $value;
}

$lat = null;
$lng = null;
if (isset($_GET['lat']) || isset($_GET['lng'])) {
    $lat = coordinate($_GET['lat'] ?? null, 90);
    $lng = coordinate($_GET['lng'] ?? null, 180);
}

$filters = [];
foreach (['q', 'area', 'shop_type', 'service_id', 'battery_model_id'] as $key) {
    $value = $_GET[$key] ?? '';
    if (!is_string($value) || strlen($value) > 640) {
        jsonError(400, 'invalid_input', 'Check the search parameters.');
    }
    $filters[$key] = trim($value);
}
if (!in_array($filters['shop_type'], ['', 'Official', 'Local'], true)) {
    jsonError(400, 'invalid_input', 'Check the search parameters.');
}
foreach (['service_id', 'battery_model_id'] as $key) {
    $id = $filters[$key];
    if ($id !== '' && (!ctype_digit($id) || (int) $id < 1 || (int) $id > 4294967295)) {
        jsonError(400, 'invalid_input', 'Check the search parameters.');
    }
}

try {
    $shops = verifiedShops($lat, $lng, $filters);
    echo json_encode(['shops' => $shops], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Shop lookup failed with code ' . $error->getCode());
    jsonError(500, 'server_error', 'Shops could not be loaded.');
}
