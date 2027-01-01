<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';

// #6 Public battery browser. Filters are optional and combined with AND.
// The query string is built only from fixed SQL pieces; every value is bound.

// Values for the filter dropdowns, taken from the catalog itself.
function batteryFilterOptions(): array
{
    $db = db();
    return [
        'brands' => $db->query('SELECT brand_id, brand_name FROM brand ORDER BY brand_name')->fetch_all(MYSQLI_ASSOC),
        'voltages' => array_column($db->query('SELECT DISTINCT voltage_v FROM battery_model ORDER BY voltage_v')->fetch_all(), 0),
        'capacities' => array_column($db->query('SELECT DISTINCT capacity_ah FROM battery_model ORDER BY capacity_ah')->fetch_all(), 0),
        'chemistries' => array_column($db->query('SELECT DISTINCT chemistry FROM battery_model ORDER BY chemistry')->fetch_all(), 0),
    ];
}

// $filters keys (all optional): brand ('local' or a brand ID), origin
// ('Official'/'Local'), q (model number text), voltage, capacity, chemistry,
// bike_model_id (already checked to be the signed-in customer's bike).
function browseBatteries(array $filters): array
{
    $where = [];
    $types = '';
    $values = [];
    $add = function (string $sql, string $type, $value) use (&$where, &$types, &$values) {
        $where[] = $sql;
        $types .= $type;
        $values[] = $value;
    };

    if (($filters['brand'] ?? null) === 'local') {
        $where[] = 'm.brand_id IS NULL';
    } elseif (isset($filters['brand'])) {
        $add('m.brand_id = ?', 'i', $filters['brand']);
    }
    if (isset($filters['origin'])) $add('m.origin_label = ?', 's', $filters['origin']);
    if (isset($filters['q'])) {
        // Escape LIKE wildcards so "%" and "_" in the search are literal.
        $add("m.model_number LIKE ? ESCAPE '!'", 's', '%' . strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
    }
    if (isset($filters['voltage'])) $add('m.voltage_v = ?', 's', $filters['voltage']);
    if (isset($filters['capacity'])) $add('m.capacity_ah = ?', 's', $filters['capacity']);
    if (isset($filters['chemistry'])) $add('m.chemistry = ?', 's', $filters['chemistry']);
    if (isset($filters['bike_model_id'])) {
        $add('EXISTS (SELECT 1 FROM fits f WHERE f.battery_model_id = m.battery_model_id AND f.bike_model_id = ?)',
             'i', $filters['bike_model_id']);
    }

    // in_stock_shops counts verified shops with at least one unit.
    $sql = "SELECT m.battery_model_id, m.model_number, m.voltage_v, m.capacity_ah, m.chemistry, m.list_price,
                   m.warranty_months, m.origin_label, b.brand_name,
                   (SELECT COUNT(*) FROM stocks st JOIN shop s ON s.shop_id = st.shop_id
                    WHERE st.battery_model_id = m.battery_model_id AND st.quantity_on_hand > 0
                      AND s.verification_status = 'verified') AS in_stock_shops
            FROM battery_model m
            LEFT JOIN brand b ON b.brand_id = m.brand_id"
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . ' ORDER BY m.origin_label DESC, b.brand_name, m.model_number';
    $stmt = db()->prepare($sql);
    if ($values) $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Verified shops holding each listed battery, for links to #5.
function shopsWithStock(array $batteryIds): array
{
    if (!$batteryIds) return [];
    $marks = implode(',', array_fill(0, count($batteryIds), '?'));
    $stmt = db()->prepare("SELECT st.battery_model_id, s.shop_id, s.shop_name, s.area, st.quantity_on_hand
                           FROM stocks st JOIN shop s ON s.shop_id = st.shop_id
                           WHERE st.battery_model_id IN ($marks) AND st.quantity_on_hand > 0
                             AND s.verification_status = 'verified'
                           ORDER BY s.shop_name");
    $stmt->bind_param(str_repeat('i', count($batteryIds)), ...$batteryIds);
    $stmt->execute();
    $byBattery = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $byBattery[$row['battery_model_id']][] = $row;
    }
    return $byBattery;
}

// The customer's own bike, or null: the fit filter never trusts a bike ID alone.
function customerBikeModel(int $customerId, int $bikeId): ?array
{
    $stmt = db()->prepare('SELECT k.bike_id, k.plate_number, k.bike_model_id, m.model_name
                           FROM bike k JOIN bike_model m ON m.bike_model_id = k.bike_model_id
                           WHERE k.bike_id = ? AND k.owner_customer_id = ?');
    $stmt->bind_param('ii', $bikeId, $customerId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}
