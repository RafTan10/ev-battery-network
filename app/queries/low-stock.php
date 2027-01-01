<?php
declare(strict_types=1);
require_once __DIR__ . '/operator.php';

// #30 The schema's low_stock view already holds the rule:
// quantity_on_hand <= low_stock_threshold. Add model details for the alert.
function lowStockForOperator(int $operatorId): array
{
    $stmt = db()->prepare("SELECT l.battery_model_id, m.model_number, b.brand_name,
                                  l.quantity_on_hand, l.low_stock_threshold
                           FROM shop s
                           JOIN low_stock l ON l.shop_id = s.shop_id
                           JOIN battery_model m ON m.battery_model_id = l.battery_model_id
                           LEFT JOIN brand b ON b.brand_id = m.brand_id
                           WHERE s.operator_id = ? AND s.verification_status = 'verified'
                           ORDER BY l.quantity_on_hand, m.model_number");
    $stmt->bind_param('i', $operatorId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
