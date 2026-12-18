<?php
declare(strict_types=1);
require_once __DIR__ . '/profile.php';

// #5 loads one verified shop first, then its hours, services and stock in
// separate queries. Joining services and stock in one query would repeat each
// battery row once per service.

function publicShop(int $shopId): ?array
{
    // Pending and unknown shops both return no row, so the page cannot tell them apart.
    $stmt = db()->prepare("SELECT s.shop_id, s.shop_name, s.shop_type, s.area, s.street_address,
                                  b.brand_name
                           FROM shop s
                           LEFT JOIN brand b ON b.brand_id = s.represented_brand_id
                           WHERE s.shop_id = ? AND s.verification_status = 'verified'");
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Every catalog service with this shop's offer, if any. A NULL is_available
// means no offer row exists, so the shop does not provide the service.
// Operators use the same rows on the services page (#14).
function serviceCatalogForShop(int $shopId): array
{
    $stmt = db()->prepare('SELECT t.service_type_id, t.service_name, o.is_available, o.service_rate
                           FROM service_type t
                           LEFT JOIN offers o ON o.service_type_id = t.service_type_id AND o.shop_id = ?
                           ORDER BY t.service_type_id');
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// The global swap fee in force at the given Dhaka time: the newest version
// whose effective_from is not in the future. Returns null if none exists yet.
function currentSwapRate(string $atTime): ?array
{
    $stmt = db()->prepare('SELECT effective_from, flat_fee FROM swap_rate
                           WHERE effective_from <= ?
                           ORDER BY effective_from DESC LIMIT 1');
    $stmt->bind_param('s', $atTime);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function shopStock(int $shopId): array
{
    $stmt = db()->prepare('SELECT m.battery_model_id, m.model_number, m.origin_label, m.voltage_v,
                                  m.capacity_ah, m.chemistry, m.list_price, b.brand_name, st.quantity_on_hand
                           FROM stocks st
                           JOIN battery_model m ON m.battery_model_id = st.battery_model_id
                           LEFT JOIN brand b ON b.brand_id = m.brand_id
                           WHERE st.shop_id = ?
                           ORDER BY st.quantity_on_hand = 0, m.model_number, m.battery_model_id');
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
