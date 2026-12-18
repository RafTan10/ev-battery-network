<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';

// Use the same eligibility rules for the model picker and every write.
const ELIGIBLE_MODELS = "FROM shop s
    JOIN battery_model b ON (s.shop_type = 'Local'
         OR (s.shop_type = 'Official' AND b.brand_id = s.represented_brand_id))";

function inventoryModels(int $operatorId): array
{
    $sql = "SELECT b.battery_model_id, b.model_number, b.voltage_v, b.capacity_ah,
                   br.brand_name, st.quantity_on_hand, st.low_stock_threshold "
         . ELIGIBLE_MODELS . "
            LEFT JOIN brand br ON br.brand_id = b.brand_id
            LEFT JOIN stocks st ON st.shop_id = s.shop_id AND st.battery_model_id = b.battery_model_id
            WHERE s.operator_id = ? AND s.verification_status = 'verified'
            ORDER BY b.model_number, b.battery_model_id";
    $stmt = db()->prepare($sql);
    $stmt->bind_param('i', $operatorId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function saveStock(int $operatorId, int $modelId, int $quantity, int $threshold, bool $adding): void
{
    $db = db();
    $db->begin_transaction();
    try {
        $sql = 'SELECT s.shop_id ' . ELIGIBLE_MODELS . "
                WHERE s.operator_id = ? AND s.verification_status = 'verified'
                  AND b.battery_model_id = ? FOR UPDATE";
        $check = $db->prepare($sql);
        $check->bind_param('ii', $operatorId, $modelId);
        $check->execute();
        $shop = $check->get_result()->fetch_assoc();
        if (!$shop) {
            throw new InvalidArgumentException('This model is not permitted for your shop.');
        }

        $shopId = $shop['shop_id'];
        if ($adding) {
            $stmt = $db->prepare('INSERT INTO stocks (shop_id, battery_model_id, quantity_on_hand, low_stock_threshold)
                                  VALUES (?, ?, ?, ?)');
            $stmt->bind_param('iiii', $shopId, $modelId, $quantity, $threshold);
        } else {
            $existing = $db->prepare('SELECT shop_id FROM stocks WHERE shop_id = ? AND battery_model_id = ? FOR UPDATE');
            $existing->bind_param('ii', $shopId, $modelId);
            $existing->execute();
            if (!$existing->get_result()->fetch_row()) {
                throw new InvalidArgumentException('Add this battery model before updating its stock.');
            }
            $stmt = $db->prepare('UPDATE stocks SET quantity_on_hand = ?, low_stock_threshold = ?
                                  WHERE shop_id = ? AND battery_model_id = ?');
            $stmt->bind_param('iiii', $quantity, $threshold, $shopId, $modelId);
        }
        $stmt->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
