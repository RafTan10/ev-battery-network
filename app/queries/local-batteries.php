<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/../operator-tools.php';

// #16 A local battery model has no brand. The schema then labels it 'Local'
// (generated origin_label) and requires origin_local_shop_id, a foreign key to
// (shop_id, shop_type) that only a Local shop can satisfy.

function localModelsByShop(int $shopId): array
{
    $stmt = db()->prepare('SELECT m.battery_model_id, m.model_number, m.voltage_v, m.capacity_ah, m.chemistry,
                                  m.list_price, m.warranty_months, m.origin_label, st.quantity_on_hand
                           FROM battery_model m
                           LEFT JOIN stocks st ON st.battery_model_id = m.battery_model_id AND st.shop_id = m.origin_local_shop_id
                           WHERE m.origin_local_shop_id = ?
                           ORDER BY m.model_number, m.battery_model_id');
    $stmt->bind_param('i', $shopId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// $model holds validated strings: model_number, voltage_v, capacity_ah, chemistry,
// list_price, plus an int warranty_months. $stock is [quantity, threshold] or null.
function addLocalModel(int $operatorId, array $model, ?array $stock): int
{
    $db = db();
    $db->begin_transaction();
    try {
        $shop = lockVerifiedShop($operatorId);
        if ($shop['shop_type'] !== 'Local') {
            throw new InvalidArgumentException('Only local shops can add local battery models. Official shops stock their brand\'s catalog.');
        }
        $shopId = (int) $shop['shop_id'];

        // The shop row is locked, so two requests cannot both pass this check.
        $same = $db->prepare('SELECT battery_model_id FROM battery_model
                              WHERE origin_local_shop_id = ? AND model_number = ?');
        $same->bind_param('is', $shopId, $model['model_number']);
        $same->execute();
        if ($same->get_result()->fetch_row()) {
            throw new InvalidArgumentException('Your shop already has a local model called ' . $model['model_number'] . '.');
        }

        $insert = $db->prepare('INSERT INTO battery_model
                                    (model_number, voltage_v, capacity_ah, chemistry, list_price, warranty_months,
                                     brand_id, origin_local_shop_id)
                                VALUES (?, ?, ?, ?, ?, ?, NULL, ?)');
        $insert->bind_param('sssssii', $model['model_number'], $model['voltage_v'], $model['capacity_ah'],
                            $model['chemistry'], $model['list_price'], $model['warranty_months'], $shopId);
        $insert->execute();
        $modelId = $db->insert_id;

        // Optional first stock row in the same transaction: both rows or neither.
        if ($stock !== null) {
            $stockRow = $db->prepare('INSERT INTO stocks (shop_id, battery_model_id, quantity_on_hand, low_stock_threshold)
                                      VALUES (?, ?, ?, ?)');
            $stockRow->bind_param('iiii', $shopId, $modelId, $stock[0], $stock[1]);
            $stockRow->execute();
        }
        $db->commit();
        return $modelId;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
